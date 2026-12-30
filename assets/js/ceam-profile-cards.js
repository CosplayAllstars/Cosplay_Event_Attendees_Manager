/* Profile card popups (0.103.1).
   The grid is minis only; clicking one opens its popup
   (a native dialog) with the full size card, its caption
   and the Download button. Without this script the mini
   still links straight to the full card. */
(function () {
	'use strict';
	document.querySelectorAll('[data-ceam-card-dialog]').forEach(function (link) {
		link.addEventListener('click', function (event) {
			var dialog = document.getElementById(link.getAttribute('data-ceam-card-dialog'));
			if (!dialog || typeof dialog.showModal !== 'function') {
				return;
			}
			event.preventDefault();
			dialog.showModal();
		});
	});
	document.querySelectorAll('.ceam-profile-card-dialog').forEach(function (dialog) {
		var close = dialog.querySelector('.ceam-profile-card-dialog__close');
		if (close) {
			close.addEventListener('click', function () {
				dialog.close();
			});
		}
		dialog.addEventListener('click', function (event) {
			if (event.target === dialog) {
				dialog.close();
			}
		});
	});
})();
