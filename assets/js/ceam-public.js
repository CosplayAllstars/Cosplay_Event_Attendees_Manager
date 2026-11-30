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

(function () {
	'use strict';
	document.addEventListener('submit', function (event) {
		var form = event.target.closest('.ceam-registration-form');
		if (!form) return;
		event.preventDefault();
		var button = form.querySelector('button[type="submit"]');
		if (button) { button.disabled = true; button.dataset.originalText = button.textContent; button.textContent = 'Saving…'; }
		var data = new FormData(form);
		data.append('action', 'ceam_submit_registration');
		data.append('ceam_submit_registration', '1');
		fetch((window.ceamPublic && ceamPublic.ajaxUrl) ? ceamPublic.ajaxUrl : '/wp-admin/admin-ajax.php', {
			method: 'POST', credentials: 'same-origin', body: data
		}).then(function (response) { return response.json(); }).then(function (response) {
			var message = response && response.data && response.data.message ? response.data.message : 'The registration could not be processed.';
			var modal = document.querySelector('.ceam-result-modal');
			if (!modal) {
				modal = document.createElement('div');
				modal.className = 'ceam-result-modal';
				modal.innerHTML = '<div class="ceam-modal-backdrop"></div><div class="ceam-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ceam-modal-title"><button type="button" class="ceam-modal-close" aria-label="Close">×</button><h2 id="ceam-modal-title">Registration update</h2><div class="ceam-modal-message"></div><button type="button" class="ceam-modal-ok">Close</button></div>';
				document.body.appendChild(modal);
			}
			modal.querySelector('.ceam-modal-message').textContent = message;
			modal.classList.toggle('is-error', !response.success);
			modal.hidden = false;
			modal.setAttribute('tabindex', '-1');
			modal.querySelector('.ceam-modal-close').focus();
			if (response.success) form.reset();
		}).catch(function () {
			window.alert('The registration request failed. Please try again.');
		}).finally(function () {
			if (button) { button.disabled = false; button.textContent = button.dataset.originalText || 'Save event registration'; }
		});
	});
	document.addEventListener('click', function (event) {
		if (event.target.closest('.ceam-modal-close, .ceam-modal-ok, .ceam-modal-backdrop')) {
			var modal = event.target.closest('.ceam-result-modal') || document.querySelector('.ceam-result-modal');
			if (modal) modal.hidden = true;
		}
	});
	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') { var modal = document.querySelector('.ceam-result-modal:not([hidden])'); if (modal) modal.hidden = true; }
	});
})();
