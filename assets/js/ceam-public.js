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


// 0.27.0 (Stage 10): the dead ceam_events[] checkbox handler that
// used to sit here is removed - the field is a hidden input, so the
// handler could never match anything.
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
			var message = response && response.data && response.data.message ? response.data.message : 'The registration could not be processed. [CEAM-REG-023]';
			var modal = document.querySelector('.ceam-result-modal');
			if (!modal) {
				modal = document.createElement('div');
				modal.className = 'ceam-result-modal';
				modal.innerHTML = '<div class="ceam-modal-backdrop"></div><div class="ceam-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ceam-modal-title"><button type="button" class="ceam-modal-close" aria-label="Close">×</button><h2 id="ceam-modal-title" class="ceam-title">Registration update</h2><div class="ceam-modal-message"></div><div class="ceam-modal-summary"></div><button type="button" class="ceam-modal-ok">Close</button></div>';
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
			// 0.28.0 (Layout A): remember which event was saved,
			// so the refresh after a successful save returns to
			// that event's row (see closeModal below).
			modal.dataset.ceamEventId = (response && response.data && response.data.event_id) ? String(response.data.event_id) : '';
			// 0.27.0 (Stage 10, accessibility): remember the
			// button that opened the modal so focus can be
			// returned to it when the modal closes (see
			// closeModal below). On a successful save the page
			// reloads instead, which is its own focus reset.
			modal._ceamReturnFocus = button || null;
			modal.classList.toggle('is-error', !response.success);
			modal.hidden = false;
			modal.setAttribute('tabindex', '-1');
			modal.querySelector('.ceam-modal-close').focus();
		}).catch(function () {
			window.alert('The registration request failed. Please try again. [CEAM-REG-024]');
		}).finally(function () {
			if (button) { button.disabled = false; button.textContent = button.dataset.originalText || 'Save event registration'; }
		});
	});
	// 0.27.0 (Stage 10, accessibility): one close path for every
	// dismissal route (OK button, close button, backdrop,
	// Escape), so they all behave the same: hide the modal,
	// reload when the save succeeded, and otherwise return
	// focus to the submit button that opened it.
	function closeModal(modal) {
		if (!modal) return;
		var shouldRefresh = modal.dataset.refreshOnConfirm === '1';
		var returnFocus = modal._ceamReturnFocus || null;
		var savedEventId = modal.dataset.ceamEventId || '';
		modal.hidden = true;
		modal._ceamReturnFocus = null;
		if (shouldRefresh) {
			// 0.28.0 (Layout A): after a successful save the
			// member returns to the saved event's row - the
			// ?event= parameter reopens it server-side and the
			// anchor scrolls to it.
			if (savedEventId) {
				var target = new URL(window.location.href);
				target.searchParams.set('event', savedEventId);
				target.hash = 'ceam-event-' + savedEventId;
				window.location = target.toString();
				return;
			}
			window.location.reload(); return;
		}
		if (returnFocus && document.contains(returnFocus)) { returnFocus.focus(); }
	}
	document.addEventListener('click', function (event) {
		var confirmButton = event.target.closest('.ceam-modal-ok');
		if (confirmButton) {
			closeModal(confirmButton.closest('.ceam-result-modal'));
			return;
		}
		if (event.target.closest('.ceam-modal-close, .ceam-modal-backdrop')) {
			closeModal(event.target.closest('.ceam-result-modal') || document.querySelector('.ceam-result-modal'));
		}
	});
	document.addEventListener('keydown', function (event) {
		var modal = document.querySelector('.ceam-result-modal:not([hidden])');
		if (!modal) return;
		if (event.key === 'Escape') { closeModal(modal); return; }
		// Focus trap: while the modal is open, Tab and
		// Shift+Tab cycle through the dialog's focusable
		// elements instead of leaving for the page behind it.
		if (event.key !== 'Tab') return;
		var dialog = modal.querySelector('.ceam-modal-dialog');
		if (!dialog) return;
		var focusable = Array.prototype.slice.call(dialog.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')).filter(function (el) { return !el.disabled && el.offsetParent !== null; });
		if (!focusable.length) return;
		var first = focusable[0];
		var last = focusable[focusable.length - 1];
		if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
		else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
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
		// 0.27.0 (Stage 10, accessibility): announce the sort
		// state to assistive technology - aria-sort belongs on
		// the column header (the button's <th>), set on the
		// sorted column and removed from all the others.
		table.querySelectorAll('thead th').forEach(function (th) { th.removeAttribute('aria-sort'); });
		var header = button.closest('th');
		if (header) { header.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending'); }
		// 0.27.0 fix round (§6 accessibility): the buttons
		// themselves also announce the state - reset every sort
		// button to its plain "Sort by X" name, then mark the
		// active one with the current direction.
		table.querySelectorAll('.ceam-sort').forEach(function (b) { b.setAttribute('aria-label', 'Sort by ' + b.textContent.trim()); });
		button.setAttribute('aria-label', 'Sort by ' + button.textContent.trim() + ' (currently sorted ' + (direction === 'asc' ? 'ascending' : 'descending') + ')');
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

	// 0.28.0 (Layout A): the registration page's event rows.
	// The server renders every row's form visible, so the page
	// works in full without JavaScript; this script collapses
	// the rows on load - all but the deep-linked / just-saved
	// one, which the server marks .is-open - and wires the
	// Register now / Amend buttons to expand one row at a
	// time. A #ceam-event-<id> anchor (the My Registrations
	// Amend links) also opens its row.
	function openRow(row) {
		document.querySelectorAll('.ceam-registration .ceam-event-row').forEach(function (other) {
			var otherBody = other.querySelector('.ceam-event-row-body');
			var otherToggle = other.querySelector('[data-ceam-event-toggle]');
			if (other === row) {
				other.classList.add('is-open');
				if (otherBody) { otherBody.hidden = false; }
				if (otherToggle) { otherToggle.setAttribute('aria-expanded', 'true'); }
			} else {
				other.classList.remove('is-open');
				if (otherBody) { otherBody.hidden = true; }
				if (otherToggle) { otherToggle.setAttribute('aria-expanded', 'false'); }
			}
		});
	}
	function initRows() {
		var rows = document.querySelectorAll('.ceam-registration .ceam-event-row');
		if (!rows.length) return;
		var focusRow = null;
		if (window.location.hash && window.location.hash.indexOf('#ceam-event-') === 0) {
			try {
				focusRow = document.querySelector(window.location.hash + '.ceam-event-row');
			} catch (ignore) {
				focusRow = null;
			}
		}
		if (!focusRow) {
			focusRow = document.querySelector('.ceam-registration .ceam-event-row.is-open');
		}
		rows.forEach(function (row) {
			var body = row.querySelector('.ceam-event-row-body');
			var toggle = row.querySelector('[data-ceam-event-toggle]');
			if (!body || !toggle) return;
			var startOpen = (row === focusRow);
			row.classList.toggle('is-open', startOpen);
			body.hidden = !startOpen;
			toggle.setAttribute('aria-expanded', startOpen ? 'true' : 'false');
		});
		// Rows without a form (no activities yet, or the
		// registration window is shut) have no toggle; their
		// explanatory body always stays visible.
	}
	document.addEventListener('DOMContentLoaded', initRows);
	document.addEventListener('click', function (event) {
		var toggle = event.target.closest('[data-ceam-event-toggle]');
		if (!toggle) return;
		var row = toggle.closest('.ceam-event-row');
		if (!row) return;
		if (row.classList.contains('is-open')) {
			var body = row.querySelector('.ceam-event-row-body');
			row.classList.remove('is-open');
			if (body) { body.hidden = true; }
			toggle.setAttribute('aria-expanded', 'false');
		} else {
			openRow(row);
		}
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
	// the search hides every row. 0.36.0: each row is an
	// entry wrapper (the checkbox label plus the member's
	// personal-fields block for a held character), so the
	// filter hides whole entries, personal fields included.
	// 0.40.0: the picker is franchise-first - entries sit in
	// franchise groups, with a franchise selector beside the
	// search - and the two filters combine under one rule: an
	// entry is visible when it passes the franchise filter
	// AND the search, except that a ticked entry is always
	// visible under both, so a filter can never hide a
	// character the member has claimed (unticking it while
	// filtered re-evaluates and may then hide it). A group
	// heading shows only while one of its entries is
	// visible. With no JavaScript the full grouped list
	// shows and everything still submits.
	function applyPickerFilters(picker) {
		var search = picker.querySelector('.ceam-character-search');
		var term = search ? (search.value || '').toLocaleLowerCase() : '';
		var select = picker.querySelector('.ceam-character-franchise-filter');
		var franchise = select ? select.value : '';
		var visible = 0;
		picker.querySelectorAll('.ceam-character-group').forEach(function (group) {
			var groupVisible = 0;
			group.querySelectorAll('.ceam-character-entry').forEach(function (entry) {
				var box = entry.querySelector('input[type="checkbox"]');
				var ticked = !!(box && box.checked);
				var franchisePass = !franchise || group.getAttribute('data-franchise') === franchise;
				var searchPass = !term || (entry.dataset.search || '').indexOf(term) !== -1;
				var show = (franchisePass || ticked) && (searchPass || ticked);
				entry.hidden = !show;
				if (show) {
					groupVisible++;
				}
			});
			group.hidden = groupVisible === 0;
			visible += groupVisible;
		});
		var empty = picker.querySelector('.ceam-character-picker-empty');
		if (empty) {
			empty.hidden = visible !== 0;
		}
	}

	document.addEventListener('input', function (event) {
		if (!event.target.matches('.ceam-character-picker .ceam-character-search')) {
			return;
		}
		var picker = event.target.closest('.ceam-character-picker');
		if (picker) {
			applyPickerFilters(picker);
		}
	});

	document.addEventListener('change', function (event) {
		var target = event.target;
		if (!target.matches) {
			return;
		}
		if (target.matches('.ceam-character-picker .ceam-character-franchise-filter')) {
			var franchisePicker = target.closest('.ceam-character-picker');
			if (franchisePicker) {
				applyPickerFilters(franchisePicker);
			}
			return;
		}
		if (target.matches('.ceam-character-picker input[type="checkbox"]')) {
			var tickPicker = target.closest('.ceam-character-picker');
			if (tickPicker) {
				applyPickerFilters(tickPicker);
			}
		}
	});

	// 0.36.0: the personal-fields reveal. Ticking a character
	// that has no personal block yet builds one from the
	// template in the form - the __ID__ tokens in the field
	// names and values are replaced with the character ID (the
	// value matters since 0.60.0, for the My Favourite Cosplay
	// radio), and the name
	// field's placeholder is the row's master name. Unticking
	// hides the block again; its values still submit, but the
	// save writes personal fields only for characters the
	// member still holds, so a hidden block changes nothing.
	document.addEventListener('change', function (event) {
		var box = event.target;
		if (!box.matches || !box.matches('.ceam-character-picker input[type="checkbox"][name="ceam_character_ids[]"]')) {
			return;
		}
		var entry = box.closest('.ceam-character-entry');
		if (!entry) {
			return;
		}
		var personal = entry.querySelector('.ceam-character-personal');
		if (box.checked) {
			if (!personal) {
				var template = document.getElementById('ceam-character-personal-template');
				if (template && template.content) {
					var clone = template.content.cloneNode(true);
					personal = clone.querySelector('.ceam-character-personal');
					if (personal) {
						personal.setAttribute('data-personal-for', box.value);
						personal.querySelectorAll('input, textarea').forEach(function (field) {
							if (field.name) {
								field.name = field.name.replace('__ID__', box.value);
							}
							if (field.value && -1 !== field.value.indexOf('__ID__')) {
								field.value = field.value.replace('__ID__', box.value);
							}
						});
						var nameField = personal.querySelector('input[type="text"]');
						if (nameField && entry.getAttribute('data-master-name')) {
							nameField.placeholder = entry.getAttribute('data-master-name');
						}
						entry.appendChild(clone);
					}
				}
			}
			if (personal) {
				personal.hidden = false;
			}
		} else if (personal) {
			personal.hidden = true;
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

(function () {
	'use strict';

	// 0.28.3: the header user menu pop-out (see
	// CEAM_Login_Box::render_member_menu()). Progressive
	// enhancement: the server renders the toggle button hidden
	// and the panel as a plain list, so the menu works without
	// JavaScript. Here we unhide the button, mark the wrapper
	// .ceam-user-menu-js (the CSS then hides the panel unless
	// the wrapper is .open) and wire up toggling, Esc-to-close
	// (returning focus to the button) and outside-click-to-close.
	//
	// 0.28.6: the toggle is a small avatar (Simon's decision)
	// and on hover-capable devices the dropdown also opens on
	// hover: moving the pointer over the wrapper opens it, and
	// moving away closes it after a short grace delay so
	// diagonal movement towards the panel does not slam it
	// shut. Click/tap still toggles on every device (touch has
	// no hover), and the keyboard path is the click path, so
	// Enter/Space on the focused button keeps working.
	//
	// 0.28.9: on hover-capable devices, hover owns the open
	// state while the pointer is over the wrapper, and a
	// click landing in that state is ignored - the live
	// check of 0.28.8 found hover and click fighting (a
	// click would not reliably close a hover-opened menu,
	// and the first click just after the pointer left did
	// nothing). A click with the pointer elsewhere is the
	// keyboard path (Enter/Space fires a click on the
	// focused button) and still toggles, and on devices
	// without hover the click toggles exactly as before.
	var hoverCapable = window.matchMedia && window.matchMedia('(hover: hover)').matches;

	document.querySelectorAll('.ceam-user-menu').forEach(function (wrapper) {
		var button = wrapper.querySelector('.ceam-user-menu-button');
		var panel = wrapper.querySelector('.ceam-user-menu-panel');
		if (!button || !panel) {
			return;
		}
		var closeTimer = null;
		var pointerOver = false;

		function cancelClose() {
			if (null !== closeTimer) {
				window.clearTimeout(closeTimer);
				closeTimer = null;
			}
		}

		function openMenu() {
			cancelClose();
			wrapper.classList.add('open');
			button.setAttribute('aria-expanded', 'true');
		}

		function closeMenu() {
			cancelClose();
			wrapper.classList.remove('open');
			button.setAttribute('aria-expanded', 'false');
		}

		function scheduleClose() {
			cancelClose();
			closeTimer = window.setTimeout(closeMenu, 300);
		}

		button.hidden = false;
		wrapper.classList.add('ceam-user-menu-js');
		button.addEventListener('click', function () {
			if (hoverCapable && pointerOver) {
				return;
			}
			if (wrapper.classList.contains('open')) {
				closeMenu();
			} else {
				openMenu();
			}
		});
		if (hoverCapable) {
			wrapper.addEventListener('mouseenter', function () {
				pointerOver = true;
				openMenu();
			});
			wrapper.addEventListener('mouseleave', function () {
				pointerOver = false;
				scheduleClose();
			});
		}
		document.addEventListener('keydown', function (event) {
			if ('Escape' === event.key && wrapper.classList.contains('open')) {
				closeMenu();
				button.focus();
			}
		});
		document.addEventListener('click', function (event) {
			if (wrapper.classList.contains('open') && !wrapper.contains(event.target)) {
				closeMenu();
			}
		});
	});
})();

(function () {
	'use strict';

	// 0.34.1: the My Profile "Share my profile" copy button. The
	// server renders the member's public profile address in a
	// read-only field; this copies it to the clipboard and swaps
	// the button label to "Copied" for two seconds as the visible
	// confirmation. The Clipboard API is preferred, with the
	// older select-and-copy command as its fallback; if both
	// fail, the field is left selected so the member can still
	// copy the address by hand. Without this script the field
	// simply stays visible and manually selectable - nothing
	// about the address is hidden behind JavaScript.
	document.addEventListener('click', function (event) {
		var button = event.target.closest('.ceam-share-profile-copy');
		if (!button) {
			return;
		}
		var section = button.closest('.ceam-share-profile');
		var field = section ? section.querySelector('.ceam-share-profile-url') : null;
		if (!field) {
			return;
		}
		field.focus();
		field.select();
		field.setSelectionRange(0, field.value.length);
		var originalText = button.dataset.ceamOriginalText || button.textContent;
		button.dataset.ceamOriginalText = originalText;
		var confirmCopied = function () {
			button.textContent = 'Copied';
			window.setTimeout(function () {
				button.textContent = originalText;
			}, 2000);
		};
		var fallbackCopy = function () {
			try {
				if (document.execCommand('copy')) {
					confirmCopied();
				}
			} catch (ignore) {
				// The field stays selected for a manual copy.
			}
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(field.value).then(confirmCopied, fallbackCopy);
		} else {
			fallbackCopy();
		}
	});
})();

(function () {
	'use strict';

	// 0.41.0: the registration form's "How are you attending?"
	// role question. While "As staff" is chosen, the form's
	// character parts are hidden - the per-date character
	// pickers (.ceam-character-choice) and the costume photo
	// controls (.ceam-costume-photo), which belong to
	// attending as a character. Activity selection and the
	// event's own questions stay visible either way. The
	// state is applied on load (an existing staff
	// registration opens with its character fields already
	// hidden) and on every change of the radios. With no
	// JavaScript nothing is hidden, and the save still
	// stores no characters for a staff registration - the
	// server ignores the picks (see handle_registration()).
	function applyRole(form) {
		var checked = form.querySelector('input[type="radio"][name^="ceam_attendee_role"]:checked');
		var staff = !!checked && checked.value === 'staff';
		form.querySelectorAll('.ceam-character-choice, .ceam-costume-photo').forEach(function (el) {
			el.hidden = staff;
		});
	}
	document.querySelectorAll('.ceam-registration-form').forEach(applyRole);
	document.addEventListener('change', function (event) {
		var radio = event.target;
		if (!radio.matches || !radio.matches('.ceam-registration-form input[type="radio"][name^="ceam_attendee_role"]')) {
			return;
		}
		var form = radio.closest('.ceam-registration-form');
		if (form) {
			applyRole(form);
		}
	});
})();

// 0.58.0: the event gallery file box checks how many
// photos were chosen, in the browser, because a host
// can drop files past its own upload count before CEAM
// ever sees the submission. Over the limit it says so,
// with the server's own coded wording from the box, and
// empties the box rather than sending a quietly
// shortened batch. The server settles the count again
// and refuses an over-limit submission whole.
(function () {
	'use strict';
	document.addEventListener('change', function (event) {
		var input = event.target;
		if (!input.matches || !input.matches('input[type="file"][data-ceam-gallery-limit]')) {
			return;
		}
		if (input.files && input.files.length > parseInt(input.getAttribute('data-ceam-gallery-limit'), 10)) {
			window.alert(input.getAttribute('data-ceam-gallery-limit-message') || '');
			input.value = '';
		}
	});
})();
