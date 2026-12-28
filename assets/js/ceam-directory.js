/* Maker Resource Directory (0.99.0): the detail
   modals. The directory itself is server rendered and
   fully usable without this script: the filters are a
   plain form, and the recommend toggle is a plain
   form. This script adds the modal open and close on
   the Gallery modal pattern: a native dialog per
   resource, a Close button, and a backdrop click. */
(function () {
	'use strict';

	document.addEventListener('click', function (event) {
		var opener = event.target.closest('[data-ceam-dir-open]');
		if (opener) {
			var dialog = document.getElementById(opener.getAttribute('data-ceam-dir-open'));
			if (dialog && typeof dialog.showModal === 'function') {
				dialog.showModal();
			}
			return;
		}
		var closer = event.target.closest('[data-ceam-dir-close]');
		if (closer) {
			var own = closer.closest('dialog');
			if (own) {
				own.close();
			}
		}
	});

	document.addEventListener('click', function (event) {
		if (event.target.classList && event.target.classList.contains('ceam-dir-modal')) {
			event.target.close();
		}
	});
})();

/* Pretty filter addresses (0.101.0): as the filter form
   submits, the chosen filters are taken to their path
   address (category/<slug>, subcategory/<slug>,
   type/<slug>, plus cards for the cards view), with the
   search riding as a query. Without a path to build, the
   0.100.2 tidy runs instead: fields left empty or on
   their All default are disabled so they never reach the
   address. The form works exactly as before with this
   script absent. */
(function () {
	'use strict';
	var form = document.querySelector('.ceam-dir-controls');
	if (!form) {
		return;
	}
	function slugOf(name) {
		var field = form.querySelector('[name="' + name + '"]');
		if (!field || !field.value || field.value === '0') {
			return '';
		}
		var option = field.options ? field.options[field.selectedIndex] : null;
		return option ? (option.getAttribute('data-slug') || '') : '';
	}
	form.addEventListener('submit', function (event) {
		var segments = [];
		var orgField = form.querySelector('[name="ceam_dir_org"]');
		if (orgField && orgField.value) {
			segments.push('supplier/' + orgField.value);
		}
		var category = slugOf('ceam_dir_category');
		var subcategory = slugOf('ceam_dir_subcategory');
		if (subcategory && !category) {
			var subField = form.querySelector('[name="ceam_dir_subcategory"]');
			var subOption = subField && subField.options ? subField.options[subField.selectedIndex] : null;
			category = subOption ? (subOption.getAttribute('data-category-slug') || '') : '';
		}
		if (category) {
			segments.push('category/' + category);
		}
		if (subcategory) {
			segments.push('subcategory/' + subcategory);
		}
		var type = slugOf('ceam_dir_type');
		if (type) {
			segments.push('type/' + type);
		}
		var viewField = form.querySelector('[name="ceam_dir_view"]');
		if (viewField && viewField.value === 'cards') {
			segments.push('cards');
		}
		var search = form.querySelector('[name="ceam_dir_q"]');
		var query = search && search.value ? 'ceam_dir_q=' + encodeURIComponent(search.value) : '';
		if (segments.length || query) {
			event.preventDefault();
			var url = form.action.replace(/\/?$/, '/');
			if (segments.length) {
				url += segments.join('/') + '/';
			}
			if (query) {
				url += '?' + query;
			}
			window.location.assign(url);
			return;
		}
		var fields = form.querySelectorAll('input[name], select[name]');
		for (var i = 0; i < fields.length; i++) {
			if (fields[i].value === '' || fields[i].value === '0') {
				fields[i].setAttribute('data-ceam-tidied', '1');
				fields[i].disabled = true;
			}
		}
	});
	window.addEventListener('pageshow', function () {
		var tidied = form.querySelectorAll('[data-ceam-tidied]');
		for (var i = 0; i < tidied.length; i++) {
			tidied[i].disabled = false;
			tidied[i].removeAttribute('data-ceam-tidied');
		}
	});
})();
