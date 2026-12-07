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
				modal.innerHTML = '<div class="ceam-modal-backdrop"></div><div class="ceam-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ceam-modal-title"><button type="button" class="ceam-modal-close" aria-label="Close">×</button><h2 id="ceam-modal-title">Registration update</h2><div class="ceam-modal-message"></div><div class="ceam-modal-summary"></div><button type="button" class="ceam-modal-ok">Close</button></div>';
				document.body.appendChild(modal);
			}
			modal.querySelector('.ceam-modal-message').textContent = message;
			// 0.20.0: the confirmation summary (event, dates,
			// activities, character per date) arrives as HTML the
			// server built from escaped values, so it is safe to
			// insert. Clear it on every open so a previous
			// registration's summary never lingers.
			var summaryEl = modal.querySelector('.ceam-modal-summary');
			if (summaryEl) { summaryEl.innerHTML = (response && response.data && response.data.summary) ? response.data.summary : ''; }
			modal.dataset.refreshOnConfirm = response.success ? '1' : '0';
			modal.classList.toggle('is-error', !response.success);
			modal.hidden = false;
			modal.setAttribute('tabindex', '-1');
			modal.querySelector('.ceam-modal-close').focus();
		}).catch(function () {
			window.alert('The registration request failed. Please try again.');
		}).finally(function () {
			if (button) { button.disabled = false; button.textContent = button.dataset.originalText || 'Save event registration'; }
		});
	});
	document.addEventListener('click', function (event) {
		var confirmButton = event.target.closest('.ceam-modal-ok');
		if (confirmButton) {
			var confirmModal = confirmButton.closest('.ceam-result-modal');
			if (confirmModal) {
				var shouldRefresh = confirmModal.dataset.refreshOnConfirm === '1';
				confirmModal.hidden = true;
				if (shouldRefresh) window.location.reload();
			}
			return;
		}
		if (event.target.closest('.ceam-modal-close, .ceam-modal-backdrop')) {
			var modal = event.target.closest('.ceam-result-modal') || document.querySelector('.ceam-result-modal');
			if (modal) {
				var dismissRefresh = modal.dataset.refreshOnConfirm === '1';
				modal.hidden = true;
				if (dismissRefresh) window.location.reload();
			}
		}
	});
	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') { var modal = document.querySelector('.ceam-result-modal:not([hidden])'); if (modal) { var escapeRefresh = modal.dataset.refreshOnConfirm === '1'; modal.hidden = true; if (escapeRefresh) window.location.reload(); } }
	});
})();

(function () {
	'use strict';
	document.addEventListener('input', function (event) {
		if (!event.target.matches('.ceam-event-characters [data-ceam-filter]')) return;
		var root = event.target.closest('.ceam-event-characters');
		var filters = root.querySelectorAll('[data-ceam-filter]');
		var values = {};
		filters.forEach(function (input) { values[input.dataset.ceamFilter] = (input.value || '').toLocaleLowerCase(); });
		root.querySelectorAll('tbody tr').forEach(function (row) {
			if (row.querySelector('td[colspan]')) return;
			var cells = row.querySelectorAll('td');
			var character = (cells[0] ? cells[0].textContent : '').toLocaleLowerCase();
			var franchise = (cells[1] ? cells[1].textContent : '').toLocaleLowerCase();
			var date = row.dataset.date || '';
			row.hidden = (values.character && character.indexOf(values.character) === -1) ||
				(values.franchise && franchise.indexOf(values.franchise) === -1) ||
				(values.date && date !== values.date);
		});
	});
	document.addEventListener('click', function (event) {
		var button = event.target.closest('.ceam-event-characters .ceam-sort');
		if (!button) return;
		var table = button.closest('table');
		var index = Array.prototype.indexOf.call(button.closest('tr').children, button.parentElement);
		var body = table.querySelector('tbody');
		var rows = Array.prototype.slice.call(body.querySelectorAll('tr')).filter(function (row) { return !row.querySelector('td[colspan]'); });
		var direction = button.dataset.direction === 'asc' ? 'desc' : 'asc';
		table.querySelectorAll('.ceam-sort').forEach(function (b) { delete b.dataset.direction; });
		button.dataset.direction = direction;
		rows.sort(function (a, b) {
			var av = a.children[index].dataset.sortValue || a.children[index].textContent.trim();
			var bv = b.children[index].dataset.sortValue || b.children[index].textContent.trim();
			return av.localeCompare(bv, undefined, {numeric:true, sensitivity:'base'}) * (direction === 'asc' ? 1 : -1);
		});
		rows.forEach(function (row) { body.appendChild(row); });
	});
})();

(function () {
	'use strict';

	// 0.20.0 fix: two-step in-page confirmation for the member
	// "Withdraw from event" button. The button used to be gated
	// by an inline window.confirm(); in automated browsers
	// confirm() is auto-dismissed (returns false), which
	// cancelled the submit and made the button look completely
	// dead. The first click now arms the button and re-labels it
	// with its data-ceam-confirm-label ("Confirm withdrawal?");
	// the second click lets the form submit as normal. Without
	// this script the button submits on the first click.
	document.addEventListener('click', function (event) {
		var button = event.target.closest('.ceam-withdraw-form .ceam-withdraw-button');
		if (!button) {
			return;
		}
		if (button.dataset.ceamArmed === '1') {
			return;
		}
		event.preventDefault();
		button.dataset.ceamArmed = '1';
		button.textContent = button.dataset.ceamConfirmLabel || 'Confirm?';
	});
})();

(function () {
	'use strict';

	// 0.24.0 (Stage 7, Q1): the My Profile character picker
	// search. Typing filters the checkbox rows in the same
	// picker by their data-search text (character name and
	// franchise); ticked rows stay ticked whether they are
	// visible or not, and the "no matches" note appears when
	// the search hides every row.
	document.addEventListener('input', function (event) {
		if (!event.target.matches('.ceam-character-picker .ceam-character-search')) {
			return;
		}
		var picker = event.target.closest('.ceam-character-picker');
		if (!picker) {
			return;
		}
		var term = (event.target.value || '').toLocaleLowerCase();
		var visible = 0;
		picker.querySelectorAll('.ceam-character-option').forEach(function (option) {
			var show = !term || (option.dataset.search || '').indexOf(term) !== -1;
			option.hidden = !show;
			if (show) {
				visible++;
			}
		});
		var empty = picker.querySelector('.ceam-character-picker-empty');
		if (empty) {
			empty.hidden = visible !== 0;
		}
	});

	// 0.24.0 fix round (§2): the search box sits inside the
	// profile form, so pressing Enter in it submitted the whole
	// form (an implicit submission) instead of just filtering.
	// Enter in the search box now does nothing but filter.
	document.addEventListener('keydown', function (event) {
		if ('Enter' !== event.key) {
			return;
		}
		if (!event.target.matches('.ceam-character-picker .ceam-character-search')) {
			return;
		}
		event.preventDefault();
	});
})();

(function () {
	'use strict';

	// 0.24.0 (Stage 7, Q2): the registration form's character
	// search. Typing filters the options of the select in the
	// same .ceam-character-choice; a franchise optgroup hides
	// when none of its options match. The "Choose a character"
	// placeholder option always stays visible, and filtering
	// never changes the selected value.
	document.addEventListener('input', function (event) {
		if (!event.target.matches('.ceam-registration .ceam-character-search-select')) {
			return;
		}
		var choice = event.target.closest('.ceam-character-choice');
		var select = choice ? choice.querySelector('select') : null;
		if (!select) {
			return;
		}
		var term = (event.target.value || '').toLocaleLowerCase();
		select.querySelectorAll('option').forEach(function (option) {
			option.hidden = !!term && option.value !== '' && option.textContent.toLocaleLowerCase().indexOf(term) === -1;
		});
		select.querySelectorAll('optgroup').forEach(function (group) {
			var anyVisible = false;
			group.querySelectorAll('option').forEach(function (option) {
				if (!option.hidden) {
					anyVisible = true;
				}
			});
			group.hidden = !anyVisible;
		});
	});
})();
