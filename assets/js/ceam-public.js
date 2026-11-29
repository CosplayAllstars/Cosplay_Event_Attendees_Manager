/**
 * Cosplay Event Attendees Manager
 * Public-facing JavaScript
 *
 * Keep behaviour in this file rather than inline scripts. Add functionality
 * alongside the public components that require it.
 */
(function () {
	'use strict';
})();


(function () {
	'use strict';

	document.addEventListener('change', function (event) {
		if (!event.target.matches('.ceam-registration .ceam-event-section input[type="checkbox"]')) {
			return;
		}

		var section = event.target.closest('.ceam-event-section');
		if (!section) {
			return;
		}

		var eventToggle = section.querySelector('legend input[name="ceam_events[]"]');
		if (eventToggle && event.target !== eventToggle && event.target.checked) {
			eventToggle.checked = true;
		}
	});
})();
