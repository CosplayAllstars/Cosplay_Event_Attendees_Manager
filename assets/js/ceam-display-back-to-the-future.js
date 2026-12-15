/*
 * CEAM 0.66.0 Back to the Future inspired display.
 *
 * A skin only: every event, count and group fact arrives in
 * the shared CEAM display contract printed into the document,
 * exactly as Jarvis and the other inspired consoles receive
 * it, and the members panel is present only where the server
 * gate allowed it. This script fetches nothing and builds every
 * node with textContent.
 *
 * The time circuits are held to the contract. Destination uses
 * a confirmed event start date, or a planned month and year with
 * dashes for the day and UNCONFIRMED, never the first of the
 * month. No event clock time is in the contract, so none is
 * shown. Present is the visitor browser live clock. Last time
 * departed has no past event date in the contract, so it shows
 * only the earliest parade growth year, labelled as the first
 * Worthing Carnival year, with dashes for month and day.
 *
 * The dashboard, speedometer, time field, clock tower, town
 * square and destination plates are original canvas and CSS
 * code drawn for CEAM. No official logo, still, car artwork,
 * character artwork, traced asset, branded name or film
 * catchphrase is used. The speed test is decorative.
 */
(function () {
	'use strict';

	var data = {};
	try {
		data = JSON.parse(document.getElementById('ceam-time-data').textContent || '{}');
	} catch (error) {
		data = {};
	}
	var events = Array.isArray(data.events) ? data.events : [];
	var members = Array.isArray(data.members) ? data.members : [];
	var settings = data.settings || {};
	var perPage = Math.max(1, Math.min(3, Number(settings.events_per_page) || 3));
	var cycleSeconds = Math.max(0, Number(settings.auto_cycle_seconds) || 0);
	var selected = 0;
	var page = 0;
	var memberIndex = 0;
	var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var animated = !reduced;
	var cycling = cycleSeconds > 0 && !reduced;
	var sound = false;
	var audio = null;
	var lastCycle = Date.now();
	var mode = 'dashboard';
	var statusIndex = 0;
	var runStarted = 0;
	var runDuration = 3600;
	var tapStart = null;
	var lastTap = null;
	var grabAt = 0;
	var months = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
	var modes = {
		dashboard: {
			subtitle: 'Time circuit console, 1985 dashboard',
			online: 'CIRCUITS LIT',
			eventsTitle: 'Destination list',
			countsTitle: 'Dashboard record',
			feedTitle: 'Console log',
			clockLabel: 'TOWN CLOCK',
			host: 'SIR REGINALD, TIMEKEEPER',
			code: 'TRIP',
			locked: 'DESTINATION DATE SET',
			unconfirmed: 'DESTINATION UNCONFIRMED',
			lines: [
				'The circuits are lit and the kettle is on. Sir Reginald has checked the dates twice.',
				'No exact date has been invented. The dashes are doing honest work.',
				'Top hat straight. Monocle polished. Speedometer merely showing off.',
				'The town clock is correct, which is more than can be said for most carnival mornings.',
				'All destinations are display only. The carnival remains in Worthing.'
			],
			paint: { glow: '#35d3ff', warm: '#ffb347', sky: '#16263f' }
		},
		lightning: {
			subtitle: 'Time circuit console, lightning night',
			online: 'STORM LAMPS LIT',
			eventsTitle: 'Destination list',
			countsTitle: 'Dashboard record',
			feedTitle: 'Storm log',
			clockLabel: 'TOWN CLOCK, IN THE RAIN',
			host: 'SIR REGINALD, STORM DUTY',
			code: 'TRIP',
			locked: 'DESTINATION DATE SET',
			unconfirmed: 'DESTINATION UNCONFIRMED',
			lines: [
				'The storm is for atmosphere. The facts have not moved an inch.',
				'Sir Reginald advises a stout umbrella and a properly labelled destination.',
				'No exact date has been invented, however brightly the sky flashes.',
				'The clock tower is keeping time. The speedometer is keeping secrets.',
				'Wet pavement, warm lamps, all carnivals accounted for.'
			],
			paint: { glow: '#9be7ff', warm: '#ffd166', sky: '#0d1626' }
		}
	};

	function el(id) { return document.getElementById(id); }
	function face() { return modes[mode]; }
	function text(parent, tag, value, className) {
		var node = document.createElement(tag);
		if (className) { node.className = className; }
		node.textContent = value == null ? '' : String(value);
		parent.appendChild(node);
		return node;
	}
	function clear(node) { while (node && node.firstChild) { node.removeChild(node.firstChild); } }
	function beep(frequency, seconds, slideTo) {
		if (!sound) { return; }
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();
			var oscillator = audio.createOscillator();
			var gain = audio.createGain();
			var length = seconds || 0.14;
			oscillator.type = 'triangle';
			oscillator.frequency.setValueAtTime(frequency || 660, audio.currentTime);
			if (slideTo) { oscillator.frequency.exponentialRampToValueAtTime(slideTo, audio.currentTime + length); }
			gain.gain.setValueAtTime(0.035, audio.currentTime);
			gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + length);
			oscillator.connect(gain); gain.connect(audio.destination);
			oscillator.start(); oscillator.stop(audio.currentTime + length + 0.02);
		} catch (error) { sound = false; }
	}
	function pages() { return Math.max(1, Math.ceil(events.length / perPage)); }
	function pageEvents() { return events.slice(page * perPage, page * perPage + perPage); }
	function slotRatios(count) {
		if (count < 2) { return [0.5]; }
		if (count === 2) { return [0.35, 0.65]; }
		return [0.24, 0.5, 0.76];
	}
	function select(index, announce) {
		if (!events.length) { return; }
		selected = ((index % events.length) + events.length) % events.length;
		page = Math.floor(selected / perPage);
		runStarted = 0;
		renderEvents(); renderTarget();
		if (!animated) { draw(0); }
		if (announce) { beep(events[selected].state === 'unconfirmed' ? 392 : 659); }
	}
	/*
	 * The circuits, honestly. A confirmed destination is the
	 * contract start date exactly, split as text so no timezone
	 * can move it. A planned destination is its planned month
	 * and year only, dashes for the day, and UNCONFIRMED. A
	 * planned event with no month is dashes throughout. The
	 * contract carries no event clock time and no past event
	 * date, so destination shows no clock time and last time
	 * departed shows only the earliest growth year.
	 */
	function circuit(prefix, month, day, year) {
		el(prefix + '-month').textContent = month;
		el(prefix + '-day').textContent = day;
		el(prefix + '-year').textContent = year;
	}
	function renderCircuits(event) {
		var date = event && typeof event.start_date === 'string'
			? event.start_date.match(/^(\d{4})-(\d{2})-(\d{2})$/) : null;
		var month = event && typeof event.planned_month === 'string'
			? event.planned_month.match(/^(\d{4})-(\d{2})$/) : null;
		if (event && event.state !== 'unconfirmed' && date && months[Number(date[2]) - 1]) {
			circuit('ceam-time-dest', months[Number(date[2]) - 1], date[3], date[1]);
			el('ceam-time-dest-state').textContent = event.state_label || 'CONFIRMED';
		} else if (event && month && months[Number(month[2]) - 1]) {
			circuit('ceam-time-dest', months[Number(month[2]) - 1], '--', month[1]);
			el('ceam-time-dest-state').textContent = 'UNCONFIRMED';
		} else {
			circuit('ceam-time-dest', '---', '--', '----');
			el('ceam-time-dest-state').textContent = event ? 'UNCONFIRMED' : 'NO DESTINATION';
		}
		var rows = data.group && Array.isArray(data.group.growth) ? data.group.growth : [];
		var years = rows.map(function (row) { return Number(row.year); }).filter(function (year) { return year > 0; });
		circuit('ceam-time-last', '---', '--', years.length ? String(Math.min.apply(null, years)) : '----');
		el('ceam-time-last-note').textContent = years.length
			? 'FIRST WORTHING CARNIVAL YEAR. YEAR ONLY, FROM THE PARADE RECORD.'
			: 'NO PAST DATE IN THE DISPLAY RECORD.';
	}
	function renderPresent(now) {
		circuit('ceam-time-present', months[now.getMonth()],
			String(now.getDate()).padStart(2, '0'), String(now.getFullYear()));
		el('ceam-time-present-time').textContent =
			String(now.getHours()).padStart(2, '0') + ':' +
			String(now.getMinutes()).padStart(2, '0') + ':' +
			String(now.getSeconds()).padStart(2, '0');
	}
	function renderEvents() {
		var list = el('ceam-time-event-list'); clear(list);
		if (!events.length) {
			text(list, 'p', 'No destinations are set at the moment.', 'ceam-time-empty');
		}
		pageEvents().forEach(function (event, offset) {
			var index = page * perPage + offset;
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'ceam-time-event' + (event.state === 'unconfirmed' ? ' is-unconfirmed' : '');
			button.setAttribute('aria-pressed', index === selected ? 'true' : 'false');
			text(button, 'span', String(index + 1).padStart(2, '0'), 'ceam-time-event-plate');
			var copy = document.createElement('span'); copy.className = 'ceam-time-event-copy';
			text(copy, 'span', face().code + ' ' + String(index + 1).padStart(2, '0') + '  ' + event.state_label, 'ceam-time-event-code');
			text(copy, 'strong', event.title);
			text(copy, 'span', event.date_label, 'ceam-time-event-date');
			text(copy, 'span', [event.location, event.postcode].filter(Boolean).join(', '), 'ceam-time-event-place');
			button.appendChild(copy);
			button.addEventListener('click', function () { lastCycle = Date.now(); select(index, true); });
			list.appendChild(button);
		});
		el('ceam-time-event-range').textContent = events.length ? events.length + ' EVENTS' : 'NO EVENTS';
		el('ceam-time-event-page').textContent = 'Page ' + (page + 1) + ' of ' + pages();
		el('ceam-time-events-previous').disabled = pages() < 2;
		el('ceam-time-events-next').disabled = pages() < 2;
	}
	function countdown(event) {
		var box = el('ceam-time-countdown'); clear(box);
		if (!event || !event.countdown_target) {
			text(box, 'p', event ? 'UNCONFIRMED. No exact date, so no countdown.' : 'Awaiting a destination.', 'ceam-time-unconfirmed');
			return;
		}
		var target = new Date(event.countdown_target);
		var seconds = Math.max(0, Math.floor((target.getTime() - Date.now()) / 1000));
		var units = [
			[Math.floor(seconds / 86400), 'DAYS'],
			[Math.floor(seconds % 86400 / 3600), 'HOURS'],
			[Math.floor(seconds % 3600 / 60), 'MINUTES'],
			[seconds % 60, 'SECONDS']
		];
		units.forEach(function (unit) {
			var cell = document.createElement('div');
			text(cell, 'strong', String(unit[0]).padStart(2, '0'));
			text(cell, 'span', unit[1]);
			box.appendChild(cell);
		});
	}
	function renderTarget() {
		var event = events[selected];
		var intel = el('ceam-time-intel'); clear(intel);
		renderCircuits(event);
		if (!event) {
			el('ceam-time-lock').textContent = 'NO DESTINATION CHOSEN';
			el('ceam-time-target-title').textContent = 'Cosplay Allstars';
			el('ceam-time-target-meta').textContent = 'Create. Inspire. Unite.';
			countdown(null); return;
		}
		el('ceam-time-lock').textContent = event.state === 'unconfirmed' ? face().unconfirmed : face().locked;
		el('ceam-time-target-title').textContent = event.title;
		el('ceam-time-target-meta').textContent = [event.date_label, event.location, event.postcode].filter(Boolean).join('  |  ');
		if (event.cover_url) {
			var image = document.createElement('img');
			image.src = event.cover_url; image.alt = ''; image.loading = 'lazy';
			intel.appendChild(image);
		}
		text(intel, 'p', 'TOWN ALMANAC, ENTRY ' + String(selected + 1).padStart(2, '0'), 'ceam-time-file-head');
		var list = document.createElement('dl');
		[['Status', event.state_label], ['Date', event.date_label], ['Venue', event.location], ['Postcode', event.postcode], ['Type', event.event_type]].forEach(function (pair) {
			if (!pair[1]) { return; }
			text(list, 'dt', pair[0]); text(list, 'dd', pair[1]);
		});
		intel.appendChild(list);
		if (event.url) {
			var link = text(intel, 'a', 'View event', 'ceam-time-link');
			link.href = event.url;
		}
		countdown(event);
	}
	function renderCounts() {
		var box = el('ceam-time-counts'); clear(box);
		(data.counts || []).forEach(function (count) {
			var cell = document.createElement('div'); cell.className = 'ceam-time-count';
			var copy = document.createElement('div');
			text(copy, 'span', count.label); text(copy, 'small', count.detail);
			cell.appendChild(copy);
			text(cell, 'strong', count.value);
			box.appendChild(cell);
		});
		el('ceam-time-history').textContent = data.group ? data.group.history : '';
		el('ceam-time-motto').textContent = data.group ? data.group.motto.toUpperCase() : '';
		var growth = el('ceam-time-growth'); clear(growth);
		var rows = data.group && Array.isArray(data.group.growth) ? data.group.growth : [];
		var maximum = Math.max.apply(null, rows.map(function (row) { return Number(row.value) || 0; }).concat([1]));
		rows.forEach(function (row) {
			var column = document.createElement('div'); column.className = 'ceam-time-marker-col';
			text(column, 'strong', row.label);
			var road = document.createElement('span'); road.className = 'ceam-time-road';
			var fill = document.createElement('span'); fill.className = 'ceam-time-road-fill';
			fill.style.height = Math.max(7, Number(row.value) / maximum * 100) + '%';
			road.appendChild(fill);
			column.appendChild(road);
			text(column, 'span', row.year, 'ceam-time-marker-year');
			growth.appendChild(column);
		});
	}
	function renderCharacter() {
		var box = el('ceam-time-character'); clear(box);
		var character = data.character || {};
		if (character.image_url) {
			var image = document.createElement('img');
			image.src = character.image_url;
			image.alt = 'Sir Reginald beside an original time console, ' + (character.name || 'Sir Reginald Clawsworth III');
			box.appendChild(image);
		}
		var copy = document.createElement('div');
		text(copy, 'h3', character.name || '');
		text(copy, 'p', character.also_known || '', 'ceam-time-aka');
		text(copy, 'p', character.description || '');
		var list = document.createElement('ul');
		(character.facts || []).forEach(function (fact) { text(list, 'li', fact); });
		copy.appendChild(list); box.appendChild(copy);
	}
	function renderMember() {
		if (!members.length) { return; }
		el('ceam-time-members-panel').hidden = false;
		var member = members[memberIndex % members.length];
		var box = el('ceam-time-member'); clear(box);
		if (member.photo_url) {
			var image = document.createElement('img');
			image.src = member.photo_url; image.alt = member.name; image.loading = 'lazy';
			box.appendChild(image);
		} else {
			text(box, 'div', 'CA', 'ceam-time-member-placeholder');
		}
		var copy = document.createElement('div');
		var heading = text(copy, 'h3', '');
		var link = text(heading, 'a', member.name); link.href = member.url;
		if (member.favourite) { text(copy, 'p', 'Favourite cosplay: ' + member.favourite, 'ceam-time-favourite'); }
		text(copy, 'p', member.bio || 'A Cosplay Allstars member.', 'ceam-time-bio');
		box.appendChild(copy);
	}
	function renderFeed() {
		var feed = el('ceam-time-feed'); clear(feed);
		var confirmed = events.filter(function (event) { return event.state === 'confirmed'; }).length;
		var unconfirmed = events.length - confirmed;
		[
			'TOWN ....... WORTHING',
			'MODE ....... ' + (mode === 'dashboard' ? '1985 DASHBOARD' : 'LIGHTNING NIGHT'),
			'CIRCUITS ... LIT',
			'CONFIRMED .. ' + confirmed,
			'UNCONFIRMED  ' + unconfirmed,
			'MEMBERS .... ' + (members.length ? 'AUTHORISED' : 'NOT IN THIS RESPONSE'),
			'SOUND ...... ' + (sound ? 'ON' : 'OFF'),
			'DATA ....... COSPLAY ALLSTARS'
		].forEach(function (line) { text(feed, 'li', line); });
		el('ceam-time-generated').textContent = data.generated_at ? 'Data ' + new Date(data.generated_at).toLocaleString() : '';
	}
	function setControl(id, value) {
		var button = el(id);
		button.setAttribute('aria-pressed', value ? 'true' : 'false');
		var span = button.querySelector('span');
		if (span) { span.textContent = value ? 'ON' : 'OFF'; }
	}
	function setMode(next, announce) {
		mode = modes[next] ? next : 'dashboard';
		el('ceam-time').setAttribute('data-mode', mode);
		el('ceam-time-mode-dashboard').setAttribute('aria-pressed', mode === 'dashboard' ? 'true' : 'false');
		el('ceam-time-mode-lightning').setAttribute('aria-pressed', mode === 'lightning' ? 'true' : 'false');
		el('ceam-time-subtitle').textContent = face().subtitle;
		el('ceam-time-online-label').textContent = face().online;
		el('ceam-time-events-title').textContent = face().eventsTitle;
		el('ceam-time-counts-title').textContent = face().countsTitle;
		el('ceam-time-feed-title').textContent = face().feedTitle;
		el('ceam-time-clock-label').textContent = face().clockLabel;
		el('ceam-time-host-name').textContent = face().host;
		statusIndex = statusIndex % face().lines.length;
		if (!reduced || announce) { el('ceam-time-status').textContent = face().lines[statusIndex]; }
		renderEvents(); renderTarget(); renderFeed();
		if (!animated) { draw(0); }
		if (announce) { beep(mode === 'dashboard' ? 523 : 784, 0.2, mode === 'dashboard' ? 659 : 1046); }
	}
	function clock() {
		var now = new Date();
		renderPresent(now);
		el('ceam-time-clock').textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
		el('ceam-time-date').textContent = now.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).toUpperCase();
		if (events[selected] && events[selected].countdown_target) { countdown(events[selected]); }
		if (cycling && cycleSeconds && Date.now() - lastCycle >= cycleSeconds * 1000) {
			lastCycle = Date.now();
			if (events.length > 1) { select(selected + 1, false); }
			if (members.length > 1) { memberIndex = (memberIndex + 1) % members.length; renderMember(); }
			statusIndex = (statusIndex + 1) % face().lines.length;
			el('ceam-time-status').textContent = face().lines[statusIndex];
		}
	}

	function fit(canvas) {
		var ratio = Math.min(2, window.devicePixelRatio || 1);
		var rect = canvas.getBoundingClientRect();
		var width = Math.max(1, Math.round(rect.width * ratio));
		var height = Math.max(1, Math.round(rect.height * ratio));
		if (canvas.width !== width || canvas.height !== height) { canvas.width = width; canvas.height = height; }
		return ratio;
	}
	function roundRect(ctx, x, y, w, h, r) {
		r = Math.min(r, w / 2, h / 2);
		ctx.beginPath();
		ctx.moveTo(x + r, y);
		ctx.lineTo(x + w - r, y); ctx.arcTo(x + w, y, x + w, y + r, r);
		ctx.lineTo(x + w, y + h - r); ctx.arcTo(x + w, y + h, x + w - r, y + h, r);
		ctx.lineTo(x + r, y + h); ctx.arcTo(x, y + h, x, y + h - r, r);
		ctx.lineTo(x, y + r); ctx.arcTo(x, y, x + r, y, r);
		ctx.closePath();
	}
	function ease(value) {
		value = Math.max(0, Math.min(1, value));
		return value * value * (3 - 2 * value);
	}
	/*
	 * The speed test timeline, in one place: the needle climbs
	 * to 88, holds while the time field flares and light trails
	 * run along the cowl, then settles back to rest. It is a
	 * display test only. It sets no date, and an unconfirmed
	 * destination stays unconfirmed throughout.
	 */
	function runState() {
		if (!animated || !runStarted) { return { speed: 0, flare: 0, running: 0 }; }
		var ms = Date.now() - runStarted;
		if (ms >= runDuration) { runStarted = 0; return { speed: 0, flare: 0, running: 0 }; }
		if (ms < 2200) { return { speed: 88 * ease(ms / 2200), flare: ease(ms / 2200) * 0.55, running: 1 }; }
		if (ms < 2900) { return { speed: 88, flare: 1, running: 1 }; }
		return { speed: 88 * (1 - ease((ms - 2900) / 700)), flare: 1 - ease((ms - 2900) / 700), running: 1 };
	}
	function lamp(ctx, x, y, h, ratio, warm) {
		ctx.strokeStyle = '#101722'; ctx.lineWidth = Math.max(2.5, 4 * ratio); ctx.lineCap = 'round';
		ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x, y - h); ctx.stroke();
		ctx.beginPath(); ctx.moveTo(x - 9 * ratio, y); ctx.lineTo(x + 9 * ratio, y); ctx.stroke();
		var glow = ctx.createRadialGradient(x, y - h, ratio, x, y - h, 34 * ratio);
		glow.addColorStop(0, 'rgba(255,220,160,.95)');
		glow.addColorStop(0.35, 'rgba(255,179,71,.45)');
		glow.addColorStop(1, 'rgba(255,179,71,0)');
		ctx.fillStyle = glow;
		ctx.beginPath(); ctx.arc(x, y - h, 34 * ratio, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = '#101722';
		ctx.beginPath();
		ctx.moveTo(x - 11 * ratio, y - h - 6 * ratio); ctx.lineTo(x, y - h - 18 * ratio);
		ctx.lineTo(x + 11 * ratio, y - h - 6 * ratio); ctx.closePath(); ctx.fill();
		ctx.fillStyle = warm;
		roundRect(ctx, x - 7 * ratio, y - h - 6 * ratio, 14 * ratio, 17 * ratio, 4 * ratio); ctx.fill();
	}
	function building(ctx, x, y, w, h, ratio, tone, seed) {
		ctx.fillStyle = tone; ctx.fillRect(x, y - h, w, h);
		ctx.fillStyle = '#101722';
		ctx.beginPath();
		ctx.moveTo(x - 5 * ratio, y - h); ctx.lineTo(x + w * 0.5, y - h - h * 0.20);
		ctx.lineTo(x + w + 5 * ratio, y - h); ctx.closePath(); ctx.fill();
		ctx.fillRect(x + w * 0.76, y - h - h * 0.26, w * 0.10, h * 0.20);
		var cols = Math.max(2, Math.round(w / (34 * ratio)));
		var rows = Math.max(2, Math.round(h / (42 * ratio)));
		for (var r = 0; r < rows; r++) {
			for (var c = 0; c < cols; c++) {
				var lit = ((r * 7 + c * 3 + seed) % 5) !== 0;
				ctx.fillStyle = lit ? 'rgba(255,205,130,.92)' : 'rgba(20,32,50,.95)';
				ctx.fillRect(x + w * (c + 0.28) / cols, y - h + h * (r + 0.22) / rows,
					w / cols * 0.44, h / rows * 0.52);
				ctx.fillStyle = 'rgba(10,16,26,.75)';
				ctx.fillRect(x + w * (c + 0.49) / cols, y - h + h * (r + 0.22) / rows,
					Math.max(1.2, 2 * ratio), h / rows * 0.52);
			}
		}
	}
	/* An original stone clock tower. Its hands show the visitor
	   browser live time, the same clock as the present circuit. */
	function clockTower(ctx, x, ground, w, h, ratio) {
		var top = ground - h;
		ctx.fillStyle = '#334155'; ctx.fillRect(x, top + h * 0.16, w, h * 0.84);
		ctx.fillStyle = '#283548'; ctx.fillRect(x + w * 0.62, top + h * 0.16, w * 0.38, h * 0.84);
		ctx.strokeStyle = 'rgba(12,20,34,.55)'; ctx.lineWidth = Math.max(1, 1.6 * ratio);
		for (var i = 1; i < 9; i++) {
			ctx.beginPath(); ctx.moveTo(x, top + h * (0.16 + i * 0.093));
			ctx.lineTo(x + w, top + h * (0.16 + i * 0.093)); ctx.stroke();
		}
		ctx.fillStyle = '#1b2637';
		ctx.beginPath();
		ctx.moveTo(x - w * 0.10, top + h * 0.18); ctx.lineTo(x + w * 0.5, top);
		ctx.lineTo(x + w * 1.10, top + h * 0.18); ctx.closePath(); ctx.fill();
		ctx.strokeStyle = '#c9a45c'; ctx.lineWidth = Math.max(1.6, 2.6 * ratio);
		ctx.beginPath(); ctx.moveTo(x + w * 0.5, top); ctx.lineTo(x + w * 0.5, top - 16 * ratio); ctx.stroke();
		ctx.fillStyle = '#c9a45c';
		ctx.beginPath(); ctx.arc(x + w * 0.5, top - 19 * ratio, 4 * ratio, 0, Math.PI * 2); ctx.fill();
		[-0.06, 0.92].forEach(function (at) {
			ctx.fillStyle = '#283548'; ctx.fillRect(x + w * at, top + h * 0.10, w * 0.14, h * 0.12);
			ctx.fillStyle = '#1b2637';
			ctx.beginPath();
			ctx.moveTo(x + w * at - 3 * ratio, top + h * 0.11);
			ctx.lineTo(x + w * (at + 0.07), top + h * 0.035);
			ctx.lineTo(x + w * (at + 0.14) + 3 * ratio, top + h * 0.11);
			ctx.closePath(); ctx.fill();
		});
		var cx = x + w * 0.5, cy = top + h * 0.34, r = Math.min(w * 0.36, h * 0.14);
		var faceGlow = ctx.createRadialGradient(cx, cy, ratio, cx, cy, r * 1.7);
		faceGlow.addColorStop(0, 'rgba(255,230,180,.5)'); faceGlow.addColorStop(1, 'rgba(255,230,180,0)');
		ctx.fillStyle = faceGlow;
		ctx.beginPath(); ctx.arc(cx, cy, r * 1.7, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = '#f3e7c8'; ctx.strokeStyle = '#c9a45c'; ctx.lineWidth = Math.max(3, 5 * ratio);
		ctx.beginPath(); ctx.arc(cx, cy, r, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
		for (var tick = 0; tick < 12; tick++) {
			var a = tick * Math.PI / 6;
			ctx.strokeStyle = '#243044'; ctx.lineWidth = Math.max(1.6, (tick % 3 ? 2 : 3.4) * ratio);
			ctx.beginPath();
			ctx.moveTo(cx + Math.sin(a) * r * 0.80, cy - Math.cos(a) * r * 0.80);
			ctx.lineTo(cx + Math.sin(a) * r * 0.92, cy - Math.cos(a) * r * 0.92);
			ctx.stroke();
		}
		var now = new Date();
		var hour = ((now.getHours() % 12) + now.getMinutes() / 60) * Math.PI / 6;
		var minute = (now.getMinutes() + now.getSeconds() / 60) * Math.PI / 30;
		ctx.strokeStyle = '#16213a'; ctx.lineCap = 'round';
		ctx.lineWidth = Math.max(3, 5 * ratio);
		ctx.beginPath(); ctx.moveTo(cx, cy); ctx.lineTo(cx + Math.sin(hour) * r * 0.52, cy - Math.cos(hour) * r * 0.52); ctx.stroke();
		ctx.lineWidth = Math.max(2, 3.4 * ratio);
		ctx.beginPath(); ctx.moveTo(cx, cy); ctx.lineTo(cx + Math.sin(minute) * r * 0.78, cy - Math.cos(minute) * r * 0.78); ctx.stroke();
		ctx.fillStyle = '#c9a45c';
		ctx.beginPath(); ctx.arc(cx, cy, 4.5 * ratio, 0, Math.PI * 2); ctx.fill();
		[0.58, 0.76].forEach(function (at, index) {
			ctx.fillStyle = index ? '#101a2a' : 'rgba(255,205,130,.9)';
			roundRect(ctx, cx - w * 0.10, top + h * at, w * 0.20, h * 0.10, w * 0.09); ctx.fill();
		});
		ctx.fillStyle = '#101a2a';
		roundRect(ctx, cx - w * 0.17, ground - h * 0.15, w * 0.34, h * 0.15, w * 0.15); ctx.fill();
	}
	function speedometer(ctx, cx, cy, r, speed, ratio, cssW, t) {
		var shell = ctx.createLinearGradient(cx - r, cy - r, cx + r, cy + r);
		shell.addColorStop(0, '#d7dde2'); shell.addColorStop(0.45, '#7c8791');
		shell.addColorStop(0.72, '#c3ccd3'); shell.addColorStop(1, '#3c454e');
		ctx.fillStyle = shell;
		ctx.beginPath(); ctx.arc(cx, cy, r * 1.08, 0, Math.PI * 2); ctx.fill();
		var dial = ctx.createRadialGradient(cx, cy - r * 0.3, r * 0.1, cx, cy, r);
		dial.addColorStop(0, '#243044'); dial.addColorStop(0.72, '#111a2a'); dial.addColorStop(1, '#080d18');
		ctx.fillStyle = dial;
		ctx.beginPath(); ctx.arc(cx, cy, r, 0, Math.PI * 2); ctx.fill();
		function angle(value) { return Math.PI * 0.78 + (value / 100) * Math.PI * 1.44; }
		/* The lit arc up to the needle, then the red test band. */
		ctx.lineCap = 'round';
		ctx.strokeStyle = 'rgba(120,150,180,.30)'; ctx.lineWidth = Math.max(4, 8 * ratio);
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.86, angle(0), angle(100)); ctx.stroke();
		ctx.strokeStyle = '#d93a2b';
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.86, angle(84), angle(92)); ctx.stroke();
		if (speed > 0.5) {
			ctx.strokeStyle = face().paint.glow;
			ctx.shadowColor = face().paint.glow; ctx.shadowBlur = 14 * ratio;
			ctx.beginPath(); ctx.arc(cx, cy, r * 0.86, angle(0), angle(Math.min(100, speed))); ctx.stroke();
			ctx.shadowBlur = 0;
		}
		for (var value = 0; value <= 100; value += 5) {
			var a = angle(value), major = value % 20 === 0;
			ctx.strokeStyle = value === 85 || value === 90 ? '#ff7a6a' : '#dbe7f2';
			ctx.lineWidth = Math.max(1.4, (major ? 3.2 : 1.8) * ratio);
			ctx.beginPath();
			ctx.moveTo(cx + Math.cos(a) * r * (major ? 0.72 : 0.77), cy + Math.sin(a) * r * (major ? 0.72 : 0.77));
			ctx.lineTo(cx + Math.cos(a) * r * 0.82, cy + Math.sin(a) * r * 0.82);
			ctx.stroke();
			if (major) {
				ctx.fillStyle = '#e8f1f8';
				ctx.font = '700 ' + Math.round(Math.max(10 * ratio, r * 0.15)) + 'px "Share Tech Mono", monospace';
				ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
				ctx.fillText(String(value), cx + Math.cos(a) * r * 0.58, cy + Math.sin(a) * r * 0.58);
			}
		}
		var test = angle(88);
		ctx.fillStyle = '#ff5a47';
		ctx.shadowColor = '#ff5a47'; ctx.shadowBlur = (animated ? 8 + Math.sin(t * 3) * 4 : 8) * ratio;
		ctx.beginPath(); ctx.arc(cx + Math.cos(test) * r * 0.86, cy + Math.sin(test) * r * 0.86, 6 * ratio, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;
		ctx.fillStyle = '#8fb3cc';
		ctx.font = '700 ' + Math.round(Math.max(8 * ratio, r * 0.10)) + 'px "Share Tech Mono", monospace';
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		ctx.fillText(cssW < 500 ? 'MPH' : 'MILES PER HOUR', cx, cy + r * 0.42);
		/* A seven segment style readout of the test speed. */
		ctx.fillStyle = '#160b08'; ctx.strokeStyle = '#3c454e'; ctx.lineWidth = Math.max(1.6, 2.6 * ratio);
		roundRect(ctx, cx - r * 0.30, cy + r * 0.54, r * 0.60, r * 0.26, 6 * ratio); ctx.fill(); ctx.stroke();
		ctx.fillStyle = '#ff6a3d';
		ctx.shadowColor = '#ff6a3d'; ctx.shadowBlur = 10 * ratio;
		ctx.font = '700 ' + Math.round(Math.max(13 * ratio, r * 0.21)) + 'px "Share Tech Mono", monospace';
		ctx.fillText(String(Math.round(speed)).padStart(2, '0'), cx, cy + r * 0.68);
		ctx.shadowBlur = 0;
		var na = angle(Math.max(0, Math.min(100, speed)));
		ctx.strokeStyle = '#ff5a47'; ctx.lineWidth = Math.max(3, 5.5 * ratio); ctx.lineCap = 'round';
		ctx.shadowColor = 'rgba(0,0,0,.6)'; ctx.shadowBlur = 5 * ratio;
		ctx.beginPath();
		ctx.moveTo(cx - Math.cos(na) * r * 0.16, cy - Math.sin(na) * r * 0.16);
		ctx.lineTo(cx + Math.cos(na) * r * 0.80, cy + Math.sin(na) * r * 0.80);
		ctx.stroke(); ctx.shadowBlur = 0;
		var hub = ctx.createRadialGradient(cx - 3 * ratio, cy - 3 * ratio, ratio, cx, cy, r * 0.13);
		hub.addColorStop(0, '#eef3f6'); hub.addColorStop(0.6, '#8b969f'); hub.addColorStop(1, '#30373d');
		ctx.fillStyle = hub;
		ctx.beginPath(); ctx.arc(cx, cy, r * 0.12, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = 'rgba(200,230,255,.10)';
		ctx.beginPath(); ctx.ellipse(cx - r * 0.34, cy - r * 0.52, r * 0.52, r * 0.24, -0.6, 0, Math.PI * 2); ctx.fill();
	}
	/* The time field: an original glass case with three glowing
	   coil arms round a brass core. Decorative, generic name. */
	function timeField(ctx, x, y, w, h, flare, ratio, t, cssW) {
		ctx.fillStyle = '#141b26'; ctx.strokeStyle = '#8b969f'; ctx.lineWidth = Math.max(2.2, 3.6 * ratio);
		roundRect(ctx, x, y, w, h, 14 * ratio); ctx.fill(); ctx.stroke();
		var inner = ctx.createRadialGradient(x + w / 2, y + h * 0.52, ratio, x + w / 2, y + h * 0.52, w * 0.72);
		inner.addColorStop(0, flare > 0.4 ? 'rgba(120,225,255,.55)' : 'rgba(53,211,255,.24)');
		inner.addColorStop(1, 'rgba(5,10,20,.92)');
		ctx.fillStyle = inner;
		roundRect(ctx, x + 8 * ratio, y + 8 * ratio, w - 16 * ratio, h - 16 * ratio, 10 * ratio); ctx.fill();
		ctx.fillStyle = '#d7dde2';
		ctx.font = '700 ' + Math.round(Math.max(8 * ratio, Math.min(13 * ratio, w * 0.082))) + 'px "Share Tech Mono", monospace';
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		ctx.fillText(cssW < 500 ? 'TIME FIELD' : 'TIME FIELD COIL', x + w / 2, y + h * 0.09);
		var cx = x + w / 2, cy = y + h * 0.54;
		var pulse = animated ? 0.72 + Math.sin(t * 2.6) * 0.28 : 0.8;
		[-Math.PI / 2, Math.PI / 6, Math.PI * 5 / 6].forEach(function (a) {
			var ex = cx + Math.cos(a) * w * 0.34, ey = cy + Math.sin(a) * h * 0.30;
			ctx.strokeStyle = '#5d6a76'; ctx.lineWidth = Math.max(7, 12 * ratio); ctx.lineCap = 'round';
			ctx.beginPath(); ctx.moveTo(cx, cy); ctx.lineTo(ex, ey); ctx.stroke();
			ctx.strokeStyle = face().paint.glow; ctx.lineWidth = Math.max(3, 5.5 * ratio);
			ctx.shadowColor = face().paint.glow; ctx.shadowBlur = (10 + flare * 22) * ratio * pulse;
			ctx.beginPath(); ctx.moveTo(cx, cy); ctx.lineTo(ex, ey); ctx.stroke();
			ctx.shadowBlur = 0;
			for (var i = 1; i <= 4; i++) {
				var px = cx + (ex - cx) * i / 5, py = cy + (ey - cy) * i / 5;
				ctx.strokeStyle = '#c9a45c'; ctx.lineWidth = Math.max(2, 3.4 * ratio);
				ctx.beginPath();
				ctx.moveTo(px - Math.sin(a) * 10 * ratio, py + Math.cos(a) * 10 * ratio);
				ctx.lineTo(px + Math.sin(a) * 10 * ratio, py - Math.cos(a) * 10 * ratio);
				ctx.stroke();
			}
			ctx.fillStyle = '#dff7ff';
			ctx.shadowColor = face().paint.glow; ctx.shadowBlur = (12 + flare * 20) * ratio;
			ctx.beginPath(); ctx.arc(ex, ey, (7 + flare * 4) * ratio, 0, Math.PI * 2); ctx.fill();
			ctx.shadowBlur = 0;
		});
		var core = ctx.createRadialGradient(cx - 4 * ratio, cy - 4 * ratio, ratio, cx, cy, 24 * ratio);
		core.addColorStop(0, '#fff3cf'); core.addColorStop(0.55, '#c9a45c'); core.addColorStop(1, '#6e5322');
		ctx.fillStyle = core;
		ctx.beginPath(); ctx.arc(cx, cy, Math.min(w * 0.13, 24 * ratio), 0, Math.PI * 2); ctx.fill();
		if (flare > 0.15) {
			ctx.strokeStyle = 'rgba(170,240,255,' + (0.35 + flare * 0.6) + ')';
			ctx.lineWidth = Math.max(1.4, 2.4 * ratio);
			for (var bolt = 0; bolt < 5; bolt++) {
				var ba = bolt * Math.PI * 0.42 + (animated ? Math.sin(t * 17 + bolt * 9) * 0.3 : 0);
				ctx.beginPath(); ctx.moveTo(cx, cy);
				for (var step = 1; step <= 4; step++) {
					var jitter = Math.sin(t * 31 + bolt * 13 + step * 7) * 12 * ratio;
					ctx.lineTo(cx + Math.cos(ba) * w * 0.11 * step - Math.sin(ba) * jitter,
						cy + Math.sin(ba) * h * 0.10 * step + Math.cos(ba) * jitter);
				}
				ctx.stroke();
			}
		}
		for (var led = 0; led < 8; led++) {
			var on = flare * 8 > led || led < 3;
			ctx.fillStyle = on ? (led > 5 ? '#ff5a47' : '#35d3ff') : '#223044';
			ctx.shadowColor = on ? ctx.fillStyle : 'transparent'; ctx.shadowBlur = on ? 8 * ratio : 0;
			ctx.beginPath();
			ctx.arc(x + w * (0.16 + led * 0.097), y + h * 0.92, 4.5 * ratio, 0, Math.PI * 2); ctx.fill();
			ctx.shadowBlur = 0;
		}
		ctx.fillStyle = 'rgba(200,230,255,.09)';
		ctx.beginPath();
		ctx.moveTo(x + w * 0.10, y + h * 0.96); ctx.lineTo(x + w * 0.42, y + h * 0.05);
		ctx.lineTo(x + w * 0.60, y + h * 0.05); ctx.lineTo(x + w * 0.30, y + h * 0.96);
		ctx.closePath(); ctx.fill();
	}
	function destinationPlate(ctx, cx, y, w, h, label, chosen, unconfirmed, ratio, t) {
		ctx.fillStyle = 'rgba(0,0,0,.4)';
		roundRect(ctx, cx - w / 2 + 3 * ratio, y + 5 * ratio, w, h, 9 * ratio); ctx.fill();
		var plate = ctx.createLinearGradient(cx - w / 2, y, cx + w / 2, y + h);
		plate.addColorStop(0, '#e3e9ed'); plate.addColorStop(0.5, '#aeb9c2'); plate.addColorStop(1, '#6d7984');
		ctx.fillStyle = plate; ctx.strokeStyle = '#222a33'; ctx.lineWidth = Math.max(2, 3.2 * ratio);
		roundRect(ctx, cx - w / 2, y, w, h, 9 * ratio); ctx.fill(); ctx.stroke();
		ctx.fillStyle = '#16263f';
		roundRect(ctx, cx - w / 2 + 6 * ratio, y + 6 * ratio, w - 12 * ratio, h * 0.30, 5 * ratio); ctx.fill();
		ctx.fillStyle = '#9be7ff';
		ctx.font = '700 ' + Math.round(Math.max(7 * ratio, h * 0.17)) + 'px "Share Tech Mono", monospace';
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		ctx.fillText('WORTHING', cx, y + h * 0.22);
		ctx.fillStyle = '#16213a';
		ctx.font = '700 ' + Math.round(Math.max(15 * ratio, h * 0.44)) + 'px "Share Tech Mono", monospace';
		ctx.fillText(label, cx, y + h * 0.66);
		[-0.42, 0.42].forEach(function (at) {
			ctx.fillStyle = '#3c454e';
			ctx.beginPath(); ctx.arc(cx + w * at, y + h * 0.5, 3.4 * ratio, 0, Math.PI * 2); ctx.fill();
		});
		if (unconfirmed) {
			ctx.fillStyle = '#f2b705'; ctx.strokeStyle = '#6e5322'; ctx.lineWidth = Math.max(1.6, 2.6 * ratio);
			ctx.beginPath(); ctx.arc(cx + w * 0.42, y + 2 * ratio, 13 * ratio, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
			ctx.fillStyle = '#3a2b05';
			ctx.font = '700 ' + Math.round(16 * ratio) + 'px "Barlow", sans-serif';
			ctx.fillText('?', cx + w * 0.42, y + 3 * ratio);
		}
		if (chosen) {
			ctx.strokeStyle = face().paint.glow;
			ctx.lineWidth = Math.max(2.6, 4.2 * ratio);
			ctx.setLineDash([8 * ratio, 6 * ratio]);
			ctx.lineDashOffset = animated ? -t * 26 * ratio : 0;
			ctx.shadowColor = face().paint.glow; ctx.shadowBlur = 12 * ratio;
			roundRect(ctx, cx - w / 2 - 7 * ratio, y - 7 * ratio, w + 14 * ratio, h + 14 * ratio, 12 * ratio);
			ctx.stroke();
			ctx.setLineDash([]); ctx.shadowBlur = 0;
		}
	}
	function draw(time) {
		var canvas = el('ceam-time-dashboard');
		var ratio = fit(canvas);
		var ctx = canvas.getContext('2d');
		var w = canvas.width, h = canvas.height;
		var cssW = w / ratio;
		var t = (time || 0) / 1000;
		var state = runState();
		var event = events[selected];
		var horizon = h * 0.40;

		/* Night over the town square, seen over the cowl. */
		var sky = ctx.createLinearGradient(0, 0, 0, horizon);
		sky.addColorStop(0, face().paint.sky); sky.addColorStop(0.72, '#24365a'); sky.addColorStop(1, '#3a4668');
		ctx.fillStyle = sky; ctx.fillRect(0, 0, w, h);
		for (var star = 0; star < 70; star++) {
			var sx = ((star * 173) % 997) / 997 * w;
			var sy = ((star * 91) % 389) / 389 * horizon * 0.72;
			ctx.fillStyle = 'rgba(220,238,255,' + (0.25 + ((star * 13) % 10) / 16) + ')';
			ctx.beginPath(); ctx.arc(sx, sy, Math.max(0.8, 1.5 * ratio), 0, Math.PI * 2); ctx.fill();
		}
		var moonX = w * 0.88, moonY = h * 0.085, moonR = Math.min(w * 0.035, 30 * ratio);
		var moonGlow = ctx.createRadialGradient(moonX, moonY, ratio, moonX, moonY, moonR * 3);
		moonGlow.addColorStop(0, 'rgba(230,240,255,.55)'); moonGlow.addColorStop(1, 'rgba(230,240,255,0)');
		ctx.fillStyle = moonGlow;
		ctx.beginPath(); ctx.arc(moonX, moonY, moonR * 3, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = '#e9eef5';
		ctx.beginPath(); ctx.arc(moonX, moonY, moonR, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = 'rgba(180,195,215,.65)';
		[[0.3, -0.2, 0.22], [-0.35, 0.3, 0.16], [0.05, 0.5, 0.12]].forEach(function (spot) {
			ctx.beginPath();
			ctx.arc(moonX + moonR * spot[0], moonY + moonR * spot[1], moonR * spot[2], 0, Math.PI * 2); ctx.fill();
		});
		if (mode === 'lightning') {
			ctx.fillStyle = 'rgba(16,24,42,.82)';
			for (var cloud = 0; cloud < 7; cloud++) {
				var drift = animated ? Math.sin(t * 0.12 + cloud) * 14 * ratio : 0;
				ctx.beginPath();
				ctx.ellipse(w * (0.06 + cloud * 0.16) + drift, h * (0.035 + (cloud % 3) * 0.025),
					w * 0.13, h * 0.045, 0, 0, Math.PI * 2); ctx.fill();
			}
			var flash = animated && Math.sin(t * 0.9) > 0.93;
			if (flash || state.flare > 0.7) {
				ctx.fillStyle = 'rgba(190,225,255,.20)'; ctx.fillRect(0, 0, w, horizon);
				ctx.strokeStyle = '#dff3ff'; ctx.lineWidth = Math.max(2.4, 4 * ratio); ctx.lineCap = 'round';
				ctx.shadowColor = '#9be7ff'; ctx.shadowBlur = 18 * ratio;
				ctx.beginPath();
				var bx = w * 0.70, by = h * 0.03;
				ctx.moveTo(bx, by);
				[[0.035, 0.07], [-0.012, 0.13], [0.045, 0.19], [0.008, 0.27]].forEach(function (point) {
					ctx.lineTo(bx + w * point[0], by + h * point[1]);
				});
				ctx.stroke(); ctx.shadowBlur = 0;
			}
			if (animated) {
				ctx.strokeStyle = 'rgba(180,215,245,.35)'; ctx.lineWidth = Math.max(0.8, 1.3 * ratio);
				for (var drop = 0; drop < 46; drop++) {
					var rx = ((drop * 211 + Math.floor(t * 260)) % 1009) / 1009 * w;
					var ry = ((drop * 137 + Math.floor(t * 520)) % 401) / 401 * horizon;
					ctx.beginPath(); ctx.moveTo(rx, ry); ctx.lineTo(rx - 4 * ratio, ry + 13 * ratio); ctx.stroke();
				}
			}
		}
		building(ctx, w * 0.015, horizon, w * 0.15, h * 0.20, ratio, '#24314a', 2);
		building(ctx, w * 0.335, horizon, w * 0.17, h * 0.17, ratio, '#1e2a42', 5);
		building(ctx, w * 0.53, horizon, w * 0.14, h * 0.22, ratio, '#273650', 1);
		building(ctx, w * 0.70, horizon, w * 0.16, h * 0.18, ratio, '#1e2a42', 8);
		building(ctx, w * 0.885, horizon, w * 0.11, h * 0.23, ratio, '#24314a', 4);
		clockTower(ctx, w * 0.185, horizon, w * 0.115, h * 0.365, ratio);
		/* Wet square and lamps between the buildings and cowl. */
		var square = ctx.createLinearGradient(0, horizon, 0, h * 0.50);
		square.addColorStop(0, '#2a3550'); square.addColorStop(1, '#141c2e');
		ctx.fillStyle = square; ctx.fillRect(0, horizon, w, h * 0.12);
		ctx.strokeStyle = 'rgba(150,185,225,.20)'; ctx.lineWidth = Math.max(1, 1.6 * ratio);
		for (var line = 0; line < 6; line++) {
			ctx.beginPath();
			ctx.moveTo(0, horizon + h * (0.015 + line * 0.018));
			ctx.lineTo(w, horizon + h * (0.015 + line * 0.018)); ctx.stroke();
		}
		[0.10, 0.45, 0.80].forEach(function (at) {
			lamp(ctx, w * at, horizon + h * 0.075, h * 0.13, ratio, face().paint.warm);
			ctx.fillStyle = 'rgba(255,190,100,.22)';
			ctx.beginPath();
			ctx.ellipse(w * at, horizon + h * 0.085, 26 * ratio, 6 * ratio, 0, 0, Math.PI * 2); ctx.fill();
		});

		/* The brushed steel cowl, an original dashboard with no
		   car body, badge or copied panel anywhere on it. */
		var cowlY = h * 0.455;
		var cowl = ctx.createLinearGradient(0, cowlY, 0, h);
		cowl.addColorStop(0, '#4a545f'); cowl.addColorStop(0.14, '#2b333d');
		cowl.addColorStop(0.55, '#1b222c'); cowl.addColorStop(1, '#10161f');
		ctx.fillStyle = cowl;
		ctx.beginPath();
		ctx.moveTo(0, h);
		ctx.lineTo(0, cowlY + h * 0.07);
		ctx.quadraticCurveTo(w * 0.22, cowlY - h * 0.035, w * 0.50, cowlY + h * 0.012);
		ctx.quadraticCurveTo(w * 0.80, cowlY + h * 0.055, w, cowlY + h * 0.035);
		ctx.lineTo(w, h); ctx.closePath(); ctx.fill();
		ctx.strokeStyle = 'rgba(215,225,235,.55)'; ctx.lineWidth = Math.max(2, 3.4 * ratio);
		ctx.beginPath();
		ctx.moveTo(0, cowlY + h * 0.07);
		ctx.quadraticCurveTo(w * 0.22, cowlY - h * 0.035, w * 0.50, cowlY + h * 0.012);
		ctx.quadraticCurveTo(w * 0.80, cowlY + h * 0.055, w, cowlY + h * 0.035);
		ctx.stroke();
		ctx.strokeStyle = 'rgba(180,195,210,.10)'; ctx.lineWidth = Math.max(0.7, ratio);
		for (var brush = 0; brush < 26; brush++) {
			var byy = cowlY + h * (0.06 + brush * 0.019);
			ctx.beginPath(); ctx.moveTo(0, byy); ctx.lineTo(w, byy + Math.sin(brush * 7) * 3 * ratio); ctx.stroke();
		}
		/* Light trails while the test runs. */
		if (state.running && state.flare > 0.08) {
			['#35d3ff', '#ffb347', '#ff5a47'].forEach(function (colour, index) {
				ctx.strokeStyle = colour;
				ctx.globalAlpha = 0.25 + state.flare * 0.65;
				ctx.lineWidth = Math.max(2.4, 4.5 * ratio); ctx.lineCap = 'round';
				ctx.shadowColor = colour; ctx.shadowBlur = 16 * ratio;
				var ty = cowlY + h * (0.055 + index * 0.026);
				var reach = w * (0.15 + state.flare * 0.82);
				ctx.beginPath(); ctx.moveTo(w * 0.04, ty); ctx.lineTo(Math.min(w * 0.97, w * 0.04 + reach), ty); ctx.stroke();
				ctx.shadowBlur = 0; ctx.globalAlpha = 1;
			});
		}
		/* Small tell tale lamps and switches, left of the dial. */
		var switchX = w * 0.055, switchY = h * 0.565;
		ctx.fillStyle = '#121922'; ctx.strokeStyle = '#46525e'; ctx.lineWidth = Math.max(1.8, 2.8 * ratio);
		roundRect(ctx, switchX, switchY, w * 0.115, h * 0.20, 10 * ratio); ctx.fill(); ctx.stroke();
		['#57e389', '#f2b705', '#35d3ff'].forEach(function (colour, index) {
			var on = index === 0 || state.running || (event && event.state === 'unconfirmed' && index === 1);
			ctx.fillStyle = on ? colour : '#26313d';
			ctx.shadowColor = on ? colour : 'transparent'; ctx.shadowBlur = on ? 10 * ratio : 0;
			ctx.beginPath();
			ctx.arc(switchX + w * 0.058, switchY + h * (0.038 + index * 0.045), 6.5 * ratio, 0, Math.PI * 2); ctx.fill();
			ctx.shadowBlur = 0;
		});
		for (var toggle = 0; toggle < 3; toggle++) {
			var tx = switchX + w * (0.028 + toggle * 0.032), ty2 = switchY + h * 0.175;
			ctx.strokeStyle = '#aeb9c2'; ctx.lineWidth = Math.max(2.4, 4 * ratio); ctx.lineCap = 'round';
			ctx.beginPath(); ctx.moveTo(tx, ty2);
			ctx.lineTo(tx + (toggle === 1 ? -6 : 6) * ratio, ty2 - 15 * ratio); ctx.stroke();
			ctx.fillStyle = '#222a33';
			ctx.beginPath(); ctx.arc(tx + (toggle === 1 ? -6 : 6) * ratio, ty2 - 17 * ratio, 5 * ratio, 0, Math.PI * 2); ctx.fill();
		}
		speedometer(ctx, w * 0.385, h * 0.665, Math.min(w * 0.185, h * 0.185), state.speed, ratio, cssW, t);
		timeField(ctx, w * 0.625, h * 0.525, w * 0.315, h * 0.285, state.flare, ratio, t, cssW);

		/* One numbered destination plate an event on this page. */
		var shown = pageEvents();
		var slots = slotRatios(Math.max(1, shown.length));
		var plateW = Math.min(w * 0.20, 176 * ratio), plateH = h * 0.095;
		shown.forEach(function (item, offset) {
			var index = page * perPage + offset;
			destinationPlate(ctx, w * (0.09 + slots[offset] * 0.82), h * 0.875, plateW, plateH,
				String(index + 1).padStart(2, '0'), index === selected,
				item.state === 'unconfirmed', ratio, t);
		});
		if (animated) { window.requestAnimationFrame(draw); }
	}

	el('ceam-time-events-previous').addEventListener('click', function () {
		page = (page - 1 + pages()) % pages(); selected = page * perPage; runStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(587);
	});
	el('ceam-time-events-next').addEventListener('click', function () {
		page = (page + 1) % pages(); selected = page * perPage; runStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(659);
	});
	el('ceam-time-member-next').addEventListener('click', function () {
		if (members.length) { memberIndex = (memberIndex + 1) % members.length; renderMember(); beep(784); }
	});
	el('ceam-time-mode-dashboard').addEventListener('click', function () { setMode('dashboard', true); });
	el('ceam-time-mode-lightning').addEventListener('click', function () { setMode('lightning', true); });
	/*
	 * One speed test, however it is asked for. The button sits
	 * directly under the dashboard, following Simon's claw
	 * lesson, so on a phone the button and the animation are on
	 * screen together, and a double tap or double click on the
	 * dashboard calls this same function. A test already running
	 * is left to finish, no events and a paused or reduced motion
	 * console answer in words, and a real test resets the auto
	 * cycle timer. The test sets no date: an unconfirmed
	 * destination is named as unconfirmed in the status too.
	 */
	function startRun() {
		if (animated && runStarted && Date.now() - runStarted < runDuration) { return; }
		if (!events.length) {
			el('ceam-time-status').textContent = 'No destination to test just now. The console is practising patience.';
			return;
		}
		if (animated) { runStarted = Date.now(); lastCycle = Date.now(); }
		el('ceam-time-status').textContent = animated
			? 'Speed test on trip ' + String(selected + 1).padStart(2, '0') + ', up to 88 and back. Display only' +
				(events[selected].state === 'unconfirmed' ? ', and the destination stays UNCONFIRMED.' : '.')
			: 'Animation is paused, so the chosen plate stays ringed in the lights.';
		beep(180, 1.1, 920);
	}
	el('ceam-time-run').addEventListener('click', startRun);
	/*
	 * Double tap the dashboard too, the 0.64.1 gesture exactly:
	 * a touch or pen tap must be short and nearly still, the
	 * second within half a second and near the first, a scroll,
	 * drag or pinch clears the pair, a mouse uses dblclick, and
	 * one guard stops a browser sending both routes for the same
	 * double tap firing it twice. There is no single click or
	 * single tap handler. The button under the dashboard stays
	 * the primary control, and keyboard visitors keep it, which
	 * is why the canvas stays unfocusable and aria-hidden.
	 */
	function dashboardRun() {
		var now = Date.now();
		if (now - grabAt < 700) { return; }
		grabAt = now;
		startRun();
	}
	var dashboard = el('ceam-time-dashboard');
	dashboard.addEventListener('dblclick', function (event) {
		if (event.pointerType && event.pointerType !== 'mouse') { return; }
		event.preventDefault();
		dashboardRun();
	});
	dashboard.addEventListener('pointerdown', function (event) {
		if (event.pointerType === 'mouse') { return; }
		if (tapStart) { tapStart = null; lastTap = null; return; }
		tapStart = { id: event.pointerId, time: Date.now(), x: event.clientX, y: event.clientY };
	});
	dashboard.addEventListener('pointercancel', function () {
		tapStart = null; lastTap = null;
	});
	dashboard.addEventListener('pointerup', function (event) {
		if (event.pointerType === 'mouse' || !tapStart || event.pointerId !== tapStart.id) { return; }
		var now = Date.now();
		var travelled = Math.hypot(event.clientX - tapStart.x, event.clientY - tapStart.y);
		var held = now - tapStart.time;
		tapStart = null;
		if (held > 500 || travelled > 24) { lastTap = null; return; }
		if (lastTap && now - lastTap.time <= 500 &&
			Math.hypot(event.clientX - lastTap.x, event.clientY - lastTap.y) <= 60) {
			lastTap = null;
			event.preventDefault();
			dashboardRun();
			return;
		}
		lastTap = { time: now, x: event.clientX, y: event.clientY };
	});
	el('ceam-time-cycle').addEventListener('click', function () {
		cycling = !cycling && cycleSeconds > 0; lastCycle = Date.now(); setControl('ceam-time-cycle', cycling); beep(659);
	});
	el('ceam-time-animation').addEventListener('click', function () {
		animated = !animated; if (!animated) { runStarted = 0; }
		setControl('ceam-time-animation', animated); draw(performance.now()); beep(587);
	});
	if (settings.sound_allowed) {
		el('ceam-time-sound').hidden = false;
		el('ceam-time-sound').addEventListener('click', function () {
			sound = !sound; setControl('ceam-time-sound', sound); renderFeed(); beep(784);
		});
	}
	el('ceam-time-fullscreen').addEventListener('click', function () {
		if (document.fullscreenElement) { document.exitFullscreen(); }
		else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
	});
	window.addEventListener('resize', function () { if (!animated) { draw(0); } });

	el('ceam-time-status').textContent = reduced ? 'Reduced motion respected. Animation and auto cycle are paused.' : face().lines[0];
	renderCounts(); renderCharacter(); renderMember(); renderFeed(); renderEvents(); renderTarget();
	setControl('ceam-time-cycle', cycling); setControl('ceam-time-animation', animated); setControl('ceam-time-sound', false);
	el('ceam-time-cycle').disabled = !cycleSeconds;
	clock(); window.setInterval(clock, 1000); draw(performance.now());
}());
