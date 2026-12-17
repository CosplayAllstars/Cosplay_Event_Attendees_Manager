/*
 * Unsaved Settings changes warning (0.82.0).
 *
 * Only the tab settings form can make the page dirty. Saving
 * that form clears the warning. A separate action, such as
 * the test email, warns only where settings really were
 * changed first, because leaving then would lose them.
 */
(function () {
	'use strict';
	var form = document.querySelector('[data-ceam-settings-form]');
	if (!form) {
		return;
	}
	var dirty = false;
	var saving = false;
	function changed() {
		dirty = true;
	}
	form.addEventListener('input', changed);
	form.addEventListener('change', changed);
	form.addEventListener('submit', function () {
		saving = true;
	});
	window.addEventListener('beforeunload', function (event) {
		if (!dirty || saving) {
			return;
		}
		event.preventDefault();
		event.returnValue = '';
	});
})();
