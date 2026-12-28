/* Comic Con Calendar (0.95.0): the detail modals and
   the map. The calendar itself is server rendered and
   fully usable without this script: the filters are a
   plain form, the views are plain links, and the
   attending tick is a plain form. This script adds the
   modal open and close (the Gallery modal pattern: a
   native dialog per event, a Close button, and a
   backdrop click) and builds the Leaflet map from the
   pins the page carries as JSON. If Leaflet failed to
   load, the map block is skipped and the cards below
   it still serve. */
(function () {
	'use strict';

	document.addEventListener('click', function (event) {
		var opener = event.target.closest('[data-ceam-con-open]');
		if (opener) {
			var dialog = document.getElementById(opener.getAttribute('data-ceam-con-open'));
			if (dialog && typeof dialog.showModal === 'function') {
				dialog.showModal();
			}
			return;
		}
		var closer = event.target.closest('[data-ceam-con-close]');
		if (closer) {
			var own = closer.closest('dialog');
			if (own) {
				own.close();
			}
		}
	});

	document.addEventListener('click', function (event) {
		if (event.target.classList && event.target.classList.contains('ceam-con-modal')) {
			event.target.close();
		}
	});

	var mapEl = document.getElementById('ceam-con-map');
	var dataEl = document.getElementById('ceam-con-map-data');
	if (mapEl && dataEl && typeof window.L !== 'undefined') {
		var pins;
		try {
			pins = JSON.parse(dataEl.textContent);
		} catch (error) {
			pins = null;
		}
		if (pins && pins.length) {
			var map = window.L.map(mapEl);
			window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
				maxZoom: 18,
				attribution: '&copy; OpenStreetMap contributors'
			}).addTo(map);
			var bounds = [];
			pins.forEach(function (pin) {
				var icon = window.L.divIcon({
					className: '',
					html: '<span class="ceam-con-pin" style="background:' + pin.colour + ';display:block;"></span>',
					iconSize: [18, 18],
					iconAnchor: [9, 9]
				});
				var marker = window.L.marker([pin.lat, pin.lng], { icon: icon }).addTo(map);
				var popup = document.createElement('div');
				var title = document.createElement('strong');
				title.textContent = pin.name;
				popup.appendChild(title);
				if (pin.dates) {
					popup.appendChild(document.createElement('br'));
					popup.appendChild(document.createTextNode(pin.dates));
				}
				if (pin.town) {
					popup.appendChild(document.createElement('br'));
					popup.appendChild(document.createTextNode(pin.town));
				}
				popup.appendChild(document.createElement('br'));
				var button = document.createElement('button');
				button.type = 'button';
				button.textContent = 'Details';
				button.setAttribute('data-ceam-con-open', 'ceam-con-modal-' + pin.id);
				popup.appendChild(button);
				marker.bindPopup(popup);
				bounds.push([pin.lat, pin.lng]);
			});
			if (bounds.length > 1) {
				map.fitBounds(bounds, { padding: [24, 24] });
			} else {
				map.setView(bounds[0], 10);
			}
		}
	}
})();

/* Filter address tidy (0.100.2): fields left empty are
   disabled as the filter form submits, so they never
   reach the address. Fields are re-enabled when the
   page is shown again, and the form works exactly as
   before without this script. */
(function () {
	'use strict';
	var form = document.querySelector('.ceam-con-controls');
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
