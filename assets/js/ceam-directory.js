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

/* Filter address tidy (0.100.2): fields left empty or on
   their All default are disabled as the filter form
   submits, so they never reach the address. Fields are
   re-enabled when the page is shown again, and the form
   works exactly as before without this script. */
(function () {
	'use strict';
	var form = document.querySelector('.ceam-dir-controls');
	if (!form) {
		return;
	}
	form.addEventListener('submit', function () {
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
