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
