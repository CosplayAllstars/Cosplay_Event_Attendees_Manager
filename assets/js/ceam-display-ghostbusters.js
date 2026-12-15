/*
 * CEAM 0.65.0 Ghostbusters inspired display.
 *
 * A skin only: every event, count and group fact arrives in
 * the shared CEAM display contract printed into the document,
 * exactly as Jarvis and the other inspired consoles receive
 * it, and the members panel is present only where the server
 * gate allowed it. This script fetches nothing and builds every
 * node with textContent.
 *
 * The containment unit, spectral meter, canisters, spectre and
 * containment stream here are original canvas and CSS code drawn
 * for CEAM. No official logo, still, character artwork, traced
 * asset, branded equipment name or film catchphrase is used.
 * The meter is decorative: it reacts to which event is chosen,
 * and it claims no measurement about the event itself.
 */
(function () {
	'use strict';

	var data = {};
	try {
		data = JSON.parse(document.getElementById('ceam-ghost-data').textContent || '{}');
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
	var mode = 'containment';
	var statusIndex = 0;
	var streamStarted = 0;
	var streamDuration = 3400;
	var tapStart = null;
	var lastTap = null;
	var grabAt = 0;
	var modes = {
		containment: {
			subtitle: 'Firehouse containment console',
			online: 'CONTAINMENT STEADY',
			eventsTitle: 'Call log',
			countsTitle: 'Station inventory',
			feedTitle: 'Dispatch log',
			clockLabel: 'STATION CLOCK',
			host: 'SIR REGINALD, NIGHT DUTY',
			code: 'CALL',
			locked: 'SIGNAL HELD IN CONTAINMENT',
			unconfirmed: 'SIGNAL UNCONFIRMED',
			lines: [
				'The containment unit is humming politely. Sir Reginald has checked twice.',
				'Canisters labelled, valves tight, kettle within safe reach.',
				'No exact date has been invented. The night log is firm on this.',
				'A faint green glow is normal here. Mostly.',
				'Top hat straight. Monocle polished. Carnival plans secured.'
			],
			paint: { glow: '#57e389', deep: '#123d27', lamp: '#7dffab', trim: '#f2b705' }
		},
		alarm: {
			subtitle: 'Firehouse alarm console',
			online: 'ALARM LAMPS LIT',
			eventsTitle: 'Urgent call log',
			countsTitle: 'Station inventory',
			feedTitle: 'Dispatch log',
			clockLabel: 'ALARM CLOCK',
			host: 'SIR REGINALD, ALARM DUTY',
			code: 'CALL',
			locked: 'SIGNAL HELD, LAMPS LIT',
			unconfirmed: 'SIGNAL UNCONFIRMED',
			lines: [
				'The lamps are lit for atmosphere. The facts have not moved an inch.',
				'Sir Reginald advises calm, biscuits and a properly labelled canister.',
				'No exact date has been invented, however loudly the lamps glow.',
				'The meter is showing off. The call log remains the record.',
				'All stations tidy. All carnivals accounted for.'
			],
			paint: { glow: '#ff7a45', deep: '#4a160d', lamp: '#ff4747', trim: '#f2b705' }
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
		streamStarted = 0;
		renderEvents(); renderTarget();
		if (!animated) { draw(0); }
		if (announce) { beep(events[selected].state === 'unconfirmed' ? 392 : 659); }
	}
	function renderEvents() {
		var list = el('ceam-ghost-event-list'); clear(list);
		if (!events.length) {
			text(list, 'p', 'No calls are in the log at the moment.', 'ceam-ghost-empty');
		}
		pageEvents().forEach(function (event, offset) {
			var index = page * perPage + offset;
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'ceam-ghost-event' + (event.state === 'unconfirmed' ? ' is-unconfirmed' : '');
			button.setAttribute('aria-pressed', index === selected ? 'true' : 'false');
			text(button, 'span', String(index + 1).padStart(2, '0'), 'ceam-ghost-event-canister');
			var copy = document.createElement('span'); copy.className = 'ceam-ghost-event-copy';
			text(copy, 'span', face().code + ' ' + String(index + 1).padStart(2, '0') + '  ' + event.state_label, 'ceam-ghost-event-code');
			text(copy, 'strong', event.title);
			text(copy, 'span', event.date_label, 'ceam-ghost-event-date');
			text(copy, 'span', [event.location, event.postcode].filter(Boolean).join(', '), 'ceam-ghost-event-place');
			button.appendChild(copy);
			button.addEventListener('click', function () { lastCycle = Date.now(); select(index, true); });
			list.appendChild(button);
		});
		el('ceam-ghost-event-range').textContent = events.length ? events.length + ' EVENTS' : 'NO EVENTS';
		el('ceam-ghost-event-page').textContent = 'Page ' + (page + 1) + ' of ' + pages();
		el('ceam-ghost-events-previous').disabled = pages() < 2;
		el('ceam-ghost-events-next').disabled = pages() < 2;
	}
	function countdown(event) {
		var box = el('ceam-ghost-countdown'); clear(box);
		if (!event || !event.countdown_target) {
			text(box, 'p', event ? 'UNCONFIRMED. No exact date, so no countdown.' : 'Awaiting a call to contain.', 'ceam-ghost-unconfirmed');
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
		var intel = el('ceam-ghost-intel'); clear(intel);
		if (!event) {
			el('ceam-ghost-lock').textContent = 'NO CALL CHOSEN';
			el('ceam-ghost-target-title').textContent = 'Cosplay Allstars';
			el('ceam-ghost-target-meta').textContent = 'Create. Inspire. Unite.';
			countdown(null); return;
		}
		el('ceam-ghost-lock').textContent = event.state === 'unconfirmed' ? face().unconfirmed : face().locked;
		el('ceam-ghost-target-title').textContent = event.title;
		el('ceam-ghost-target-meta').textContent = [event.date_label, event.location, event.postcode].filter(Boolean).join('  |  ');
		if (event.cover_url) {
			var image = document.createElement('img');
			image.src = event.cover_url; image.alt = ''; image.loading = 'lazy';
			intel.appendChild(image);
		}
		text(intel, 'p', 'CASE FILE ' + String(selected + 1).padStart(2, '0'), 'ceam-ghost-file-head');
		var list = document.createElement('dl');
		[['Status', event.state_label], ['Date', event.date_label], ['Venue', event.location], ['Postcode', event.postcode], ['Type', event.event_type]].forEach(function (pair) {
			if (!pair[1]) { return; }
			text(list, 'dt', pair[0]); text(list, 'dd', pair[1]);
		});
		intel.appendChild(list);
		if (event.url) {
			var link = text(intel, 'a', 'View event', 'ceam-ghost-link');
			link.href = event.url;
		}
		countdown(event);
	}
	function renderCounts() {
		var box = el('ceam-ghost-counts'); clear(box);
		(data.counts || []).forEach(function (count) {
			var cell = document.createElement('div'); cell.className = 'ceam-ghost-count';
			var copy = document.createElement('div');
			text(copy, 'span', count.label); text(copy, 'small', count.detail);
			cell.appendChild(copy);
			text(cell, 'strong', count.value);
			box.appendChild(cell);
		});
		el('ceam-ghost-history').textContent = data.group ? data.group.history : '';
		el('ceam-ghost-motto').textContent = data.group ? data.group.motto.toUpperCase() : '';
		var growth = el('ceam-ghost-growth'); clear(growth);
		var rows = data.group && Array.isArray(data.group.growth) ? data.group.growth : [];
		var maximum = Math.max.apply(null, rows.map(function (row) { return Number(row.value) || 0; }).concat([1]));
		rows.forEach(function (row) {
			var column = document.createElement('div'); column.className = 'ceam-ghost-tube-col';
			text(column, 'strong', row.label);
			var tube = document.createElement('span'); tube.className = 'ceam-ghost-tube';
			var fill = document.createElement('span'); fill.className = 'ceam-ghost-tube-fill';
			fill.style.height = Math.max(7, Number(row.value) / maximum * 100) + '%';
			tube.appendChild(fill);
			column.appendChild(tube);
			text(column, 'span', row.year, 'ceam-ghost-tube-year');
			growth.appendChild(column);
		});
	}
	function renderCharacter() {
		var box = el('ceam-ghost-character'); clear(box);
		var character = data.character || {};
		if (character.image_url) {
			var image = document.createElement('img');
			image.src = character.image_url;
			image.alt = 'Sir Reginald on containment duty, ' + (character.name || 'Sir Reginald Clawsworth III');
			box.appendChild(image);
		}
		var copy = document.createElement('div');
		text(copy, 'h3', character.name || '');
		text(copy, 'p', character.also_known || '', 'ceam-ghost-aka');
		text(copy, 'p', character.description || '');
		var list = document.createElement('ul');
		(character.facts || []).forEach(function (fact) { text(list, 'li', fact); });
		copy.appendChild(list); box.appendChild(copy);
	}
	function renderMember() {
		if (!members.length) { return; }
		el('ceam-ghost-members-panel').hidden = false;
		var member = members[memberIndex % members.length];
		var box = el('ceam-ghost-member'); clear(box);
		if (member.photo_url) {
			var image = document.createElement('img');
			image.src = member.photo_url; image.alt = member.name; image.loading = 'lazy';
			box.appendChild(image);
		} else {
			text(box, 'div', 'CA', 'ceam-ghost-member-placeholder');
		}
		var copy = document.createElement('div');
		var heading = text(copy, 'h3', '');
		var link = text(heading, 'a', member.name); link.href = member.url;
		if (member.favourite) { text(copy, 'p', 'Favourite cosplay: ' + member.favourite, 'ceam-ghost-favourite'); }
		text(copy, 'p', member.bio || 'A Cosplay Allstars member.', 'ceam-ghost-bio');
		box.appendChild(copy);
	}
	function renderFeed() {
		var feed = el('ceam-ghost-feed'); clear(feed);
		var confirmed = events.filter(function (event) { return event.state === 'confirmed'; }).length;
		var unconfirmed = events.length - confirmed;
		[
			'STATION .... WORTHING',
			'MODE ....... ' + (mode === 'containment' ? 'CONTAINMENT' : 'ALARM'),
			'UNIT ....... STEADY',
			'CONFIRMED .. ' + confirmed,
			'UNCONFIRMED  ' + unconfirmed,
			'MEMBERS .... ' + (members.length ? 'AUTHORISED' : 'NOT IN THIS RESPONSE'),
			'SOUND ...... ' + (sound ? 'ON' : 'OFF'),
			'DATA ....... COSPLAY ALLSTARS'
		].forEach(function (line) { text(feed, 'li', line); });
		el('ceam-ghost-generated').textContent = data.generated_at ? 'Data ' + new Date(data.generated_at).toLocaleString() : '';
	}
	function setControl(id, value) {
		var button = el(id);
		button.setAttribute('aria-pressed', value ? 'true' : 'false');
		var span = button.querySelector('span');
		if (span) { span.textContent = value ? 'ON' : 'OFF'; }
	}
	function setMode(next, announce) {
		mode = modes[next] ? next : 'containment';
		el('ceam-ghost').setAttribute('data-mode', mode);
		el('ceam-ghost-mode-containment').setAttribute('aria-pressed', mode === 'containment' ? 'true' : 'false');
		el('ceam-ghost-mode-alarm').setAttribute('aria-pressed', mode === 'alarm' ? 'true' : 'false');
		el('ceam-ghost-subtitle').textContent = face().subtitle;
		el('ceam-ghost-online-label').textContent = face().online;
		el('ceam-ghost-events-title').textContent = face().eventsTitle;
		el('ceam-ghost-counts-title').textContent = face().countsTitle;
		el('ceam-ghost-feed-title').textContent = face().feedTitle;
		el('ceam-ghost-clock-label').textContent = face().clockLabel;
		el('ceam-ghost-host-name').textContent = face().host;
		statusIndex = statusIndex % face().lines.length;
		if (!reduced || announce) { el('ceam-ghost-status').textContent = face().lines[statusIndex]; }
		renderEvents(); renderTarget(); renderFeed();
		if (!animated) { draw(0); }
		if (announce) { beep(mode === 'containment' ? 523 : 784, 0.2, mode === 'containment' ? 659 : 1046); }
	}
	function clock() {
		var now = new Date();
		el('ceam-ghost-clock').textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
		el('ceam-ghost-date').textContent = now.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).toUpperCase();
		if (events[selected] && events[selected].countdown_target) { countdown(events[selected]); }
		if (cycling && cycleSeconds && Date.now() - lastCycle >= cycleSeconds * 1000) {
			lastCycle = Date.now();
			if (events.length > 1) { select(selected + 1, false); }
			if (members.length > 1) { memberIndex = (memberIndex + 1) % members.length; renderMember(); }
			statusIndex = (statusIndex + 1) % face().lines.length;
			el('ceam-ghost-status').textContent = face().lines[statusIndex];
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
	 * The containment stream timeline, in one place: the chosen
	 * canister opens, the stream takes hold of the spectre, the
	 * spectre is drawn down into the canister, the doors close,
	 * and the display spectre fades back so the console is ready
	 * again. Nothing here is a fact about the event.
	 */
	function streamState() {
		if (!animated || !streamStarted) { return { stream: 0, drop: 0, open: 0, spectre: 1 }; }
		var ms = Date.now() - streamStarted;
		if (ms >= streamDuration) { streamStarted = 0; return { stream: 0, drop: 0, open: 0, spectre: 1 }; }
		if (ms < 350) { return { stream: 0, drop: 0, open: ease(ms / 350), spectre: 1 }; }
		if (ms < 1700) { return { stream: 1, drop: 0, open: 1, spectre: 1 }; }
		if (ms < 2400) { return { stream: 1, drop: ease((ms - 1700) / 700), open: 1, spectre: 1 }; }
		if (ms < 2850) { return { stream: 0, drop: 1, open: 1 - ease((ms - 2400) / 450), spectre: 0 }; }
		return { stream: 0, drop: 0, open: 0, spectre: ease((ms - 2850) / 550) };
	}
	function hazard(ctx, x, y, w, h, ratio) {
		ctx.save();
		ctx.beginPath(); ctx.rect(x, y, w, h); ctx.clip();
		ctx.fillStyle = '#f2b705'; ctx.fillRect(x, y, w, h);
		ctx.fillStyle = '#191d20';
		var step = Math.max(18 * ratio, h * 1.5);
		for (var i = -2; i * step < w + h * 2; i++) {
			ctx.beginPath();
			ctx.moveTo(x + i * step, y + h);
			ctx.lineTo(x + i * step + h, y);
			ctx.lineTo(x + i * step + h + step / 2, y);
			ctx.lineTo(x + i * step + step / 2, y + h);
			ctx.closePath(); ctx.fill();
		}
		ctx.restore();
		ctx.strokeStyle = 'rgba(0,0,0,.65)'; ctx.lineWidth = Math.max(1.4, 2 * ratio);
		ctx.strokeRect(x, y, w, h);
	}
	function rivets(ctx, x, y, w, h, ratio) {
		var points = [];
		var across = Math.max(3, Math.round(w / (72 * ratio)));
		var down = Math.max(3, Math.round(h / (72 * ratio)));
		var i;
		for (i = 0; i <= across; i++) { points.push([x + w * i / across, y]); points.push([x + w * i / across, y + h]); }
		for (i = 1; i < down; i++) { points.push([x, y + h * i / down]); points.push([x + w, y + h * i / down]); }
		points.forEach(function (point) {
			var g = ctx.createRadialGradient(point[0] - 2 * ratio, point[1] - 2 * ratio, ratio, point[0], point[1], 6 * ratio);
			g.addColorStop(0, '#d7dde2'); g.addColorStop(0.55, '#7c8791'); g.addColorStop(1, '#30373d');
			ctx.fillStyle = g;
			ctx.beginPath(); ctx.arc(point[0], point[1], 5 * ratio, 0, Math.PI * 2); ctx.fill();
		});
	}
	function gauge(ctx, x, y, r, value, ratio, label) {
		ctx.fillStyle = '#101517';
		ctx.strokeStyle = '#8b969f'; ctx.lineWidth = Math.max(2.5, 4 * ratio);
		ctx.beginPath(); ctx.arc(x, y, r, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
		ctx.fillStyle = '#e9e2c9';
		ctx.beginPath(); ctx.arc(x, y, r * 0.82, 0, Math.PI * 2); ctx.fill();
		for (var i = 0; i <= 10; i++) {
			var a = Math.PI * 0.78 + i / 10 * Math.PI * 1.44;
			ctx.strokeStyle = i > 7 ? '#c62f22' : '#333a40';
			ctx.lineWidth = Math.max(1.4, (i % 5 === 0 ? 3 : 1.8) * ratio);
			ctx.beginPath();
			ctx.moveTo(x + Math.cos(a) * r * 0.62, y + Math.sin(a) * r * 0.62);
			ctx.lineTo(x + Math.cos(a) * r * 0.76, y + Math.sin(a) * r * 0.76);
			ctx.stroke();
		}
		var needle = Math.PI * 0.78 + Math.max(0, Math.min(1, value)) * Math.PI * 1.44;
		ctx.strokeStyle = '#c62f22'; ctx.lineWidth = Math.max(2, 3.4 * ratio); ctx.lineCap = 'round';
		ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x + Math.cos(needle) * r * 0.68, y + Math.sin(needle) * r * 0.68); ctx.stroke();
		ctx.fillStyle = '#242a2f';
		ctx.beginPath(); ctx.arc(x, y, r * 0.13, 0, Math.PI * 2); ctx.fill();
		if (label) {
			ctx.fillStyle = '#4a4230';
			ctx.font = '700 ' + Math.round(Math.max(7 * ratio, r * 0.19)) + 'px "Share Tech Mono", monospace';
			ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
			ctx.fillText(label, x, y + r * 0.48);
		}
	}
	/* One original translucent spectre: a soft bell of green
	   light with a wavy hem, dark eyes and a surprised mouth.
	   Cute rather than frightening, and nobody from any film. */
	function drawSpectre(ctx, x, y, r, alpha, t, ratio) {
		if (alpha <= 0) { return; }
		ctx.save();
		ctx.globalAlpha = alpha;
		ctx.shadowColor = 'rgba(87,227,137,.95)'; ctx.shadowBlur = 26 * ratio;
		var body = ctx.createRadialGradient(x - r * 0.3, y - r * 0.45, r * 0.1, x, y, r * 1.25);
		body.addColorStop(0, 'rgba(220,255,228,.98)');
		body.addColorStop(0.45, 'rgba(125,255,171,.88)');
		body.addColorStop(1, 'rgba(24,140,76,.55)');
		ctx.fillStyle = body;
		ctx.beginPath();
		ctx.moveTo(x - r * 0.82, y + r * 0.72);
		ctx.bezierCurveTo(x - r * 0.92, y + r * 0.05, x - r * 0.78, y - r * 0.72, x - r * 0.28, y - r * 0.96);
		ctx.bezierCurveTo(x + r * 0.18, y - r * 1.18, x + r * 0.82, y - r * 0.82, x + r * 0.86, y - r * 0.10);
		ctx.bezierCurveTo(x + r * 0.90, y + r * 0.30, x + r * 0.84, y + r * 0.55, x + r * 0.82, y + r * 0.74);
		for (var i = 0; i < 4; i++) {
			var x1 = x + r * (0.82 - i * 0.41);
			var sway = animated ? Math.sin(t * 3 + i * 1.7) * r * 0.05 : 0;
			ctx.quadraticCurveTo(x1 - r * 0.10, y + r * 0.48 + sway, x1 - r * 0.205, y + r * 0.78 + sway);
			ctx.quadraticCurveTo(x1 - r * 0.31, y + r * 0.48 - sway, x1 - r * 0.41, y + r * 0.72);
		}
		ctx.closePath(); ctx.fill();
		ctx.shadowBlur = 0;
		ctx.fillStyle = 'rgba(255,255,255,.55)';
		ctx.beginPath(); ctx.ellipse(x - r * 0.38, y - r * 0.58, r * 0.20, r * 0.10, -0.6, 0, Math.PI * 2); ctx.fill();
		[-0.30, 0.30].forEach(function (offset) {
			ctx.fillStyle = '#0d2b1a';
			ctx.beginPath(); ctx.ellipse(x + r * offset, y - r * 0.24, r * 0.13, r * 0.19, 0, 0, Math.PI * 2); ctx.fill();
			ctx.fillStyle = '#eaffef';
			ctx.beginPath(); ctx.arc(x + r * offset - r * 0.04, y - r * 0.31, r * 0.045, 0, Math.PI * 2); ctx.fill();
		});
		ctx.fillStyle = '#0d2b1a';
		ctx.beginPath(); ctx.ellipse(x, y + r * 0.13, r * 0.13, r * 0.17, 0, 0, Math.PI * 2); ctx.fill();
		ctx.restore();
	}
	/* A containment stream: an amber core with two blue arcs
	   wound around it, from the emitter nozzle to the spectre. */
	function drawStream(ctx, x1, y1, x2, y2, t, ratio) {
		var dx = x2 - x1, dy = y2 - y1;
		var length = Math.max(1, Math.hypot(dx, dy));
		var nx = -dy / length, ny = dx / length;
		[
			{ colour: 'rgba(255,122,45,.95)', width: 6, amp: 7, speed: 22, phase: 0, glow: 'rgba(255,122,45,.9)' },
			{ colour: 'rgba(255,220,120,.98)', width: 2.4, amp: 5, speed: 22, phase: 0.7, glow: 'rgba(255,190,60,.9)' },
			{ colour: 'rgba(90,180,255,.95)', width: 3, amp: 20, speed: 17, phase: 2.1, glow: 'rgba(90,180,255,.9)' },
			{ colour: 'rgba(170,220,255,.85)', width: 2, amp: 20, speed: 17, phase: 5.2, glow: 'rgba(90,180,255,.8)' }
		].forEach(function (arc) {
			ctx.save();
			ctx.strokeStyle = arc.colour;
			ctx.lineWidth = Math.max(1.6, arc.width * ratio);
			ctx.lineCap = 'round'; ctx.lineJoin = 'round';
			ctx.shadowColor = arc.glow; ctx.shadowBlur = 14 * ratio;
			ctx.beginPath();
			for (var i = 0; i <= 42; i++) {
				var p = i / 42;
				var envelope = Math.sin(p * Math.PI);
				var wave = Math.sin(p * 26 - t * arc.speed + arc.phase) * arc.amp * ratio * envelope +
					Math.sin(p * 57 - t * 31 + arc.phase * 2) * arc.amp * 0.28 * ratio * envelope;
				var x = x1 + dx * p + nx * wave;
				var y = y1 + dy * p + ny * wave;
				if (i === 0) { ctx.moveTo(x, y); } else { ctx.lineTo(x, y); }
			}
			ctx.stroke();
			ctx.restore();
		});
	}
	function drawCanister(ctx, x, y, w, h, label, chosen, unconfirmed, open, ratio, t) {
		if (chosen) {
			ctx.save();
			ctx.strokeStyle = 'rgba(125,255,171,' + (animated ? 0.72 + Math.sin(t * 4) * 0.28 : 1) + ')';
			ctx.lineWidth = Math.max(2.5, 4 * ratio);
			ctx.setLineDash([8 * ratio, 7 * ratio]);
			ctx.lineDashOffset = animated ? -t * 24 * ratio : 0;
			ctx.shadowColor = 'rgba(87,227,137,.95)'; ctx.shadowBlur = 16 * ratio;
			roundRect(ctx, x - w * 0.62, y - h * 0.08, w * 1.24, h * 1.16, 14 * ratio); ctx.stroke();
			ctx.restore();
		}
		if (open > 0) {
			var cone = ctx.createLinearGradient(x, y, x, y - h * 1.15);
			cone.addColorStop(0, 'rgba(220,255,228,' + (0.72 * open) + ')');
			cone.addColorStop(1, 'rgba(87,227,137,0)');
			ctx.fillStyle = cone;
			ctx.beginPath();
			ctx.moveTo(x - w * 0.34, y + h * 0.06);
			ctx.lineTo(x - w * 0.72, y - h * 1.15);
			ctx.lineTo(x + w * 0.72, y - h * 1.15);
			ctx.lineTo(x + w * 0.34, y + h * 0.06);
			ctx.closePath(); ctx.fill();
		}
		var metal = ctx.createLinearGradient(x - w / 2, y, x + w / 2, y);
		metal.addColorStop(0, '#2b3238'); metal.addColorStop(0.22, '#79858e');
		metal.addColorStop(0.48, '#c4ccd2'); metal.addColorStop(0.78, '#5d686f'); metal.addColorStop(1, '#23292e');
		ctx.fillStyle = metal;
		ctx.strokeStyle = '#101517'; ctx.lineWidth = Math.max(1.8, 2.6 * ratio);
		roundRect(ctx, x - w / 2, y + h * 0.10, w, h * 0.90, 10 * ratio); ctx.fill(); ctx.stroke();
		/* Doors, hinged open by the stream timeline. */
		[-1, 1].forEach(function (side) {
			ctx.save();
			ctx.translate(x + side * w * 0.38, y + h * 0.10);
			ctx.rotate(side * open * 0.95);
			ctx.fillStyle = side < 0 ? '#39424a' : '#454f58';
			roundRect(ctx, side < 0 ? 0 : -w * 0.38, -h * 0.07, w * 0.38, h * 0.09, 4 * ratio); ctx.fill(); ctx.stroke();
			ctx.restore();
		});
		ctx.fillStyle = '#151a1e';
		roundRect(ctx, x - w * 0.38, y + h * 0.22, w * 0.76, h * 0.34, 7 * ratio); ctx.fill();
		var glass = ctx.createRadialGradient(x, y + h * 0.39, 2 * ratio, x, y + h * 0.39, w * 0.42);
		glass.addColorStop(0, chosen ? 'rgba(190,255,210,.98)' : 'rgba(87,227,137,.72)');
		glass.addColorStop(1, 'rgba(10,55,32,.95)');
		ctx.fillStyle = glass;
		roundRect(ctx, x - w * 0.32, y + h * 0.26, w * 0.64, h * 0.26, 6 * ratio); ctx.fill();
		hazard(ctx, x - w / 2, y + h * 0.84, w, h * 0.16, ratio);
		ctx.fillStyle = '#e9e2c9';
		roundRect(ctx, x - w * 0.26, y + h * 0.60, w * 0.52, h * 0.20, 4 * ratio); ctx.fill(); ctx.stroke();
		ctx.fillStyle = '#242a2f';
		ctx.font = '700 ' + Math.round(Math.max(11 * ratio, h * 0.15)) + 'px "Share Tech Mono", monospace';
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		ctx.fillText(label, x, y + h * 0.705);
		[-0.40, 0.40].forEach(function (offset) {
			ctx.fillStyle = chosen ? face().paint.lamp : '#31413a';
			ctx.shadowColor = chosen ? face().paint.lamp : 'transparent';
			ctx.shadowBlur = chosen ? 10 * ratio : 0;
			ctx.beginPath(); ctx.arc(x + w * offset, y + h * 0.70, Math.max(3, 4.5 * ratio), 0, Math.PI * 2); ctx.fill();
			ctx.shadowBlur = 0;
		});
		if (unconfirmed) {
			ctx.fillStyle = '#f2b705';
			ctx.strokeStyle = '#6b4d00'; ctx.lineWidth = Math.max(1.6, 2.4 * ratio);
			ctx.beginPath(); ctx.arc(x + w * 0.48, y + h * 0.08, Math.max(11 * ratio, w * 0.17), 0, Math.PI * 2); ctx.fill(); ctx.stroke();
			ctx.fillStyle = '#3d2c00';
			ctx.font = '700 ' + Math.round(Math.max(13 * ratio, w * 0.22)) + 'px Barlow, sans-serif';
			ctx.fillText('?', x + w * 0.48, y + h * 0.09);
		}
	}
	function draw(time) {
		var canvas = el('ceam-ghost-unit');
		if (!canvas) { return; }
		var ratio = fit(canvas);
		var ctx = canvas.getContext('2d');
		var w = canvas.width; var h = canvas.height;
		var cssW = w / ratio;
		var t = animated ? time / 1000 : 14;
		var paint = face().paint;
		var state = streamState();
		var event = events[selected];
		ctx.clearRect(0, 0, w, h);

		/* Night brickwork behind the unit. */
		ctx.fillStyle = '#241713'; ctx.fillRect(0, 0, w, h);
		var brickH = 26 * ratio, brickW = 86 * ratio;
		for (var row = 0; row * brickH < h; row++) {
			for (var col = -1; col * brickW < w + brickW; col++) {
				var bx = col * brickW + (row % 2) * brickW / 2;
				var shade = (row * 7 + col * 13) % 5;
				ctx.fillStyle = ['#3a211a', '#40251d', '#351e18', '#442820', '#3d231c'][Math.abs(shade)];
				ctx.fillRect(bx + 2 * ratio, row * brickH + 2 * ratio, brickW - 4 * ratio, brickH - 4 * ratio);
			}
		}
		var vignette = ctx.createRadialGradient(w / 2, h * 0.42, w * 0.12, w / 2, h / 2, w * 0.78);
		vignette.addColorStop(0, 'rgba(0,0,0,0)'); vignette.addColorStop(1, 'rgba(0,0,0,.58)');
		ctx.fillStyle = vignette; ctx.fillRect(0, 0, w, h);

		/* The riveted containment cabinet. Every measurement is a
		   share of the canvas, so the unit stays whole at phone,
		   tablet and wall screen widths. */
		var cabX = w * 0.035, cabY = h * 0.045, cabW = w * 0.93, cabH = h * 0.93;
		/* Pipes over the top, behind the cabinet face. */
		[0.16, 0.82].forEach(function (at) {
			var px = w * at;
			var pipe = ctx.createLinearGradient(px - 13 * ratio, 0, px + 13 * ratio, 0);
			pipe.addColorStop(0, '#20262b'); pipe.addColorStop(0.4, '#8b969f'); pipe.addColorStop(0.62, '#c4ccd2'); pipe.addColorStop(1, '#2b3238');
			ctx.fillStyle = pipe;
			ctx.fillRect(px - 12 * ratio, 0, 24 * ratio, cabY + h * 0.05);
			ctx.fillStyle = '#39424a';
			ctx.fillRect(px - 18 * ratio, cabY - 8 * ratio, 36 * ratio, 13 * ratio);
		});
		ctx.fillStyle = 'rgba(0,0,0,.5)';
		roundRect(ctx, cabX + 8 * ratio, cabY + 11 * ratio, cabW, cabH, 20 * ratio); ctx.fill();
		var body = ctx.createLinearGradient(cabX, cabY, cabX + cabW, cabY + cabH);
		body.addColorStop(0, '#4a545e'); body.addColorStop(0.35, '#333c44');
		body.addColorStop(0.72, '#272f36'); body.addColorStop(1, '#1b2127');
		ctx.fillStyle = body;
		ctx.strokeStyle = '#0c1013'; ctx.lineWidth = Math.max(2.4, 3.6 * ratio);
		roundRect(ctx, cabX, cabY, cabW, cabH, 20 * ratio); ctx.fill(); ctx.stroke();
		ctx.strokeStyle = 'rgba(215,221,226,.20)'; ctx.lineWidth = Math.max(1.4, 2 * ratio);
		roundRect(ctx, cabX + 10 * ratio, cabY + 10 * ratio, cabW - 20 * ratio, cabH - 20 * ratio, 14 * ratio); ctx.stroke();
		rivets(ctx, cabX + 16 * ratio, cabY + 16 * ratio, cabW - 32 * ratio, cabH - 32 * ratio, ratio);

		/* Name plate and hazard band. */
		var plateY = cabY + h * 0.026, plateH = h * 0.085;
		ctx.fillStyle = '#151a1e';
		roundRect(ctx, cabX + cabW * 0.06, plateY, cabW * 0.88, plateH, 10 * ratio); ctx.fill();
		ctx.strokeStyle = '#79858e'; ctx.stroke();
		ctx.fillStyle = '#e9e2c9';
		ctx.font = Math.round(Math.min(30 * ratio, w * 0.042)) + 'px "Black Ops One", Barlow, sans-serif';
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		ctx.fillText(cssW < 430 ? 'CONTAINMENT' : 'COSPLAY CONTAINMENT', w / 2, plateY + plateH / 2 + ratio);
		[-1, 1].forEach(function (side) {
			var lit = mode === 'alarm' && animated ? Math.sin(t * 5 + (side > 0 ? Math.PI : 0)) > 0 : true;
			ctx.fillStyle = lit ? paint.lamp : '#3a2320';
			ctx.shadowColor = lit ? paint.lamp : 'transparent'; ctx.shadowBlur = lit ? 16 * ratio : 0;
			ctx.strokeStyle = '#0c1013'; ctx.lineWidth = Math.max(1.6, 2.4 * ratio);
			ctx.beginPath(); ctx.arc(w / 2 + side * cabW * 0.40, plateY + plateH / 2, Math.max(7 * ratio, h * 0.018), 0, Math.PI * 2); ctx.fill(); ctx.stroke();
			ctx.shadowBlur = 0;
		});
		hazard(ctx, cabX + cabW * 0.06, plateY + plateH + h * 0.014, cabW * 0.88, h * 0.026, ratio);

		/* Porthole: a bolted ring over swirling green light. */
		var portX = w * 0.355, portY = h * 0.385;
		var portR = Math.min(w * 0.205, h * 0.205);
		ctx.fillStyle = '#101517';
		ctx.shadowColor = paint.glow; ctx.shadowBlur = 30 * ratio;
		ctx.beginPath(); ctx.arc(portX, portY, portR * 1.14, 0, Math.PI * 2); ctx.fill();
		ctx.shadowBlur = 0;
		var ring = ctx.createLinearGradient(portX - portR, portY - portR, portX + portR, portY + portR);
		ring.addColorStop(0, '#c4ccd2'); ring.addColorStop(0.4, '#5d686f'); ring.addColorStop(0.7, '#98a3ab'); ring.addColorStop(1, '#2b3238');
		ctx.fillStyle = ring;
		ctx.beginPath(); ctx.arc(portX, portY, portR * 1.13, 0, Math.PI * 2); ctx.fill();
		ctx.save();
		ctx.beginPath(); ctx.arc(portX, portY, portR, 0, Math.PI * 2); ctx.clip();
		var soup = ctx.createRadialGradient(portX, portY, portR * 0.05, portX, portY, portR);
		soup.addColorStop(0, mode === 'alarm' ? '#ffd9a8' : '#dcffe4');
		soup.addColorStop(0.35, paint.glow);
		soup.addColorStop(0.75, mode === 'alarm' ? '#7a2a12' : '#147a45');
		soup.addColorStop(1, paint.deep);
		ctx.fillStyle = soup; ctx.fillRect(portX - portR, portY - portR, portR * 2, portR * 2);
		for (var arm = 0; arm < 5; arm++) {
			ctx.save();
			ctx.translate(portX, portY);
			ctx.rotate((animated ? t * 0.35 : 0.6) + arm * Math.PI * 2 / 5);
			ctx.strokeStyle = 'rgba(235,255,240,' + (0.34 + arm * 0.08) + ')';
			ctx.lineWidth = Math.max(3, portR * 0.075); ctx.lineCap = 'round';
			ctx.beginPath();
			for (var s = 0; s <= 26; s++) {
				var p = s / 26;
				var a = p * 2.5;
				var rr = portR * (0.08 + p * 0.86);
				var sx = Math.cos(a) * rr, sy = Math.sin(a) * rr;
				if (s === 0) { ctx.moveTo(sx, sy); } else { ctx.lineTo(sx, sy); }
			}
			ctx.stroke();
			ctx.restore();
		}
		for (var bubble = 0; bubble < 16; bubble++) {
			var ba = bubble * 2.39996;
			var br = portR * (0.18 + (bubble % 7) * 0.115);
			var rise = animated ? Math.sin(t * 0.9 + bubble * 1.3) * portR * 0.05 : 0;
			ctx.fillStyle = 'rgba(235,255,240,.5)';
			ctx.beginPath();
			ctx.arc(portX + Math.cos(ba) * br, portY + Math.sin(ba) * br + rise, Math.max(2 * ratio, portR * (0.018 + (bubble % 3) * 0.012)), 0, Math.PI * 2);
			ctx.fill();
		}
		ctx.fillStyle = 'rgba(255,255,255,.20)';
		ctx.beginPath(); ctx.ellipse(portX - portR * 0.42, portY - portR * 0.58, portR * 0.34, portR * 0.15, -0.65, 0, Math.PI * 2); ctx.fill();
		ctx.restore();
		ctx.strokeStyle = '#0c1013'; ctx.lineWidth = Math.max(2, 3 * ratio);
		ctx.beginPath(); ctx.arc(portX, portY, portR, 0, Math.PI * 2); ctx.stroke();
		for (var bolt = 0; bolt < 12; bolt++) {
			var angle = bolt / 12 * Math.PI * 2;
			var bxx = portX + Math.cos(angle) * portR * 1.065;
			var byy = portY + Math.sin(angle) * portR * 1.065;
			var bg = ctx.createRadialGradient(bxx - 2 * ratio, byy - 2 * ratio, ratio, bxx, byy, 8 * ratio);
			bg.addColorStop(0, '#eef2f5'); bg.addColorStop(0.55, '#7c8791'); bg.addColorStop(1, '#242a2f');
			ctx.fillStyle = bg;
			ctx.beginPath(); ctx.arc(bxx, byy, Math.max(4 * ratio, portR * 0.055), 0, Math.PI * 2); ctx.fill();
		}

		/* The decorative spectral meter. It reacts to the chosen
		   call, confirmed steadier and higher, unconfirmed lower
		   and restless, and it measures nothing real. */
		var base = !event ? 0.12 : event.state === 'unconfirmed' ? 0.44 : 0.72;
		base += events.length ? (selected % 3) * 0.06 : 0;
		var wobble = animated ? Math.sin(t * (event && event.state === 'unconfirmed' ? 5.2 : 2.1)) * (event && event.state === 'unconfirmed' ? 0.13 : 0.05) : 0;
		var signal = state.stream ? 1 : Math.max(0.05, Math.min(0.96, base + wobble));
		var meterX = w * 0.665, meterY = h * 0.205, meterW = w * 0.255, meterH = h * 0.375;
		ctx.fillStyle = '#151a1e';
		ctx.strokeStyle = '#79858e'; ctx.lineWidth = Math.max(1.8, 2.6 * ratio);
		roundRect(ctx, meterX, meterY, meterW, meterH, 14 * ratio); ctx.fill(); ctx.stroke();
		ctx.fillStyle = '#e9e2c9';
		ctx.font = '700 ' + Math.round(Math.max(8 * ratio, Math.min(13 * ratio, meterW * 0.075))) + 'px "Share Tech Mono", monospace';
		ctx.textAlign = 'center';
		ctx.fillText(cssW < 500 ? 'METER' : 'SPECTRAL METER', meterX + meterW / 2, meterY + meterH * 0.09);
		/* Two raised sensor wings, the classic silhouette kept
		   generic and unbranded. */
		[-1, 1].forEach(function (side) {
			var lift = 0.35 + signal * 0.65;
			var hingeX = meterX + meterW / 2 + side * meterW * 0.16;
			var hingeY = meterY + meterH * 0.30;
			ctx.save();
			ctx.translate(hingeX, hingeY);
			ctx.rotate(side * (0.25 + lift * 0.75));
			ctx.fillStyle = '#39424a';
			ctx.strokeStyle = '#0c1013';
			roundRect(ctx, -7 * ratio, -meterH * 0.30, 14 * ratio, meterH * 0.30, 6 * ratio); ctx.fill(); ctx.stroke();
			for (var lamp = 0; lamp < 4; lamp++) {
				var on = signal * 4 > lamp;
				ctx.fillStyle = on ? (lamp > 2 ? '#ff4747' : '#f2b705') : '#2c2a20';
				ctx.shadowColor = on ? '#f2b705' : 'transparent'; ctx.shadowBlur = on ? 9 * ratio : 0;
				ctx.beginPath(); ctx.arc(0, -meterH * (0.07 + lamp * 0.07), 4 * ratio, 0, Math.PI * 2); ctx.fill();
				ctx.shadowBlur = 0;
			}
			ctx.restore();
		});
		gauge(ctx, meterX + meterW / 2, meterY + meterH * 0.47, Math.min(meterW * 0.30, meterH * 0.20), signal, ratio, cssW < 500 ? '' : 'SIGNAL');
		var ledX = meterX + meterW * 0.12, ledW = meterW * 0.76, ledY = meterY + meterH * 0.76;
		for (var led = 0; led < 12; led++) {
			var onLed = signal * 12 > led;
			ctx.fillStyle = onLed ? (led > 9 ? '#ff4747' : led > 6 ? '#f2b705' : '#57e389') : '#222a26';
			ctx.shadowColor = onLed ? ctx.fillStyle : 'transparent'; ctx.shadowBlur = onLed ? 8 * ratio : 0;
			roundRect(ctx, ledX + ledW * led / 12 + 2 * ratio, ledY, ledW / 12 - 4 * ratio, meterH * 0.075, 3 * ratio); ctx.fill();
			ctx.shadowBlur = 0;
		}
		ctx.fillStyle = '#9fb3a4';
		ctx.font = '700 ' + Math.round(Math.max(8 * ratio, Math.min(12 * ratio, meterW * 0.07))) + 'px "Share Tech Mono", monospace';
		ctx.fillText(!event ? 'NO CALL' : event.state === 'unconfirmed' ? 'UNCONFIRMED' : 'CONFIRMED', meterX + meterW / 2, meterY + meterH * 0.92);

		/* Gauges and a valve wheel under the porthole. */
		gauge(ctx, w * 0.185, h * 0.655, Math.min(w * 0.052, h * 0.062), 0.38 + signal * 0.3, ratio, '');
		gauge(ctx, w * 0.315, h * 0.655, Math.min(w * 0.052, h * 0.062), signal, ratio, '');
		var valveX = w * 0.465, valveY = h * 0.655, valveR = Math.min(w * 0.05, h * 0.06);
		ctx.save();
		ctx.translate(valveX, valveY);
		ctx.rotate(animated ? Math.sin(t * 0.5) * 0.25 : 0.3);
		ctx.strokeStyle = '#c62f22'; ctx.lineWidth = Math.max(4, 7 * ratio); ctx.lineCap = 'round';
		ctx.beginPath(); ctx.arc(0, 0, valveR, 0, Math.PI * 2); ctx.stroke();
		for (var spoke = 0; spoke < 4; spoke++) {
			var sa = spoke * Math.PI / 2 + 0.4;
			ctx.beginPath(); ctx.moveTo(0, 0); ctx.lineTo(Math.cos(sa) * valveR, Math.sin(sa) * valveR); ctx.stroke();
		}
		ctx.fillStyle = '#7c1d14';
		ctx.beginPath(); ctx.arc(0, 0, valveR * 0.24, 0, Math.PI * 2); ctx.fill();
		ctx.restore();
		/* The stream emitter, mounted at the left of the rack. */
		var emitX = w * 0.085, emitY = h * 0.80;
		ctx.fillStyle = '#151a1e';
		ctx.strokeStyle = '#79858e'; ctx.lineWidth = Math.max(1.8, 2.6 * ratio);
		roundRect(ctx, emitX - w * 0.032, emitY - h * 0.075, w * 0.064, h * 0.15, 9 * ratio); ctx.fill(); ctx.stroke();
		for (var cell = 0; cell < 4; cell++) {
			ctx.fillStyle = state.stream || cell < 3 ? '#57e389' : '#22302a';
			ctx.shadowColor = '#57e389'; ctx.shadowBlur = state.stream ? 10 * ratio : 4 * ratio;
			ctx.fillRect(emitX - w * 0.020, emitY - h * 0.052 + cell * h * 0.030, w * 0.040, h * 0.016);
			ctx.shadowBlur = 0;
		}

		/* The canister rack: one numbered canister an event on this
		   page, a question mark on an unconfirmed one, and the
		   spectre over the chosen canister. */
		var rackY = h * 0.775, canH = h * 0.175;
		var canW = Math.min(w * 0.17, 150 * ratio);
		ctx.fillStyle = 'rgba(0,0,0,.35)';
		roundRect(ctx, cabX + cabW * 0.13, rackY + canH * 0.92, cabW * 0.80, h * 0.022, 6 * ratio); ctx.fill();
		var shown = pageEvents();
		var slots = slotRatios(Math.max(1, shown.length));
		var chosenX = w * 0.5;
		shown.forEach(function (item, offset) {
			var index = page * perPage + offset;
			var x = w * (0.10 + slots[offset] * 0.82);
			if (index === selected) { chosenX = x; }
			drawCanister(ctx, x, rackY, canW, canH, String(index + 1).padStart(2, '0'),
				index === selected, item.state === 'unconfirmed', index === selected ? state.open : 0, ratio, t);
		});
		if (shown.length) {
			var spectreR = Math.max(28 * ratio, Math.min(w * 0.062, h * 0.082));
			var bob = animated && !state.stream ? Math.sin(t * 1.8) * 7 * ratio : 0;
			var shake = state.stream && state.drop < 1 ? Math.sin(t * 34) * 5 * ratio : 0;
			var spectreX = chosenX + shake;
			var spectreY = (rackY - spectreR * 1.25 + bob) * (1 - state.drop) + (rackY + canH * 0.18) * state.drop;
			if (state.stream) {
				drawStream(ctx, emitX + w * 0.035, emitY - h * 0.055, spectreX, spectreY, t, ratio);
			}
			drawSpectre(ctx, spectreX, spectreY, spectreR * (1 - state.drop * 0.35), state.spectre, t, ratio);
		}

		if (animated) { window.requestAnimationFrame(draw); }
	}

	el('ceam-ghost-events-previous').addEventListener('click', function () {
		page = (page - 1 + pages()) % pages(); selected = page * perPage; streamStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(587);
	});
	el('ceam-ghost-events-next').addEventListener('click', function () {
		page = (page + 1) % pages(); selected = page * perPage; streamStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(659);
	});
	el('ceam-ghost-member-next').addEventListener('click', function () {
		if (members.length) { memberIndex = (memberIndex + 1) % members.length; renderMember(); beep(784); }
	});
	el('ceam-ghost-mode-containment').addEventListener('click', function () { setMode('containment', true); });
	el('ceam-ghost-mode-alarm').addEventListener('click', function () { setMode('alarm', true); });
	/*
	 * One containment stream, however it is asked for. The Start
	 * the Containment Stream button sits directly under the unit,
	 * following Simon's claw lesson, so on a phone the button and
	 * the animation are on screen together, and a double tap or
	 * double click on the unit calls this same function. A stream
	 * already running is left to finish, no events and a paused
	 * or reduced motion console answer in words, and a real stream
	 * resets the auto cycle timer, like choosing an event does.
	 */
	function startStream() {
		if (animated && streamStarted && Date.now() - streamStarted < streamDuration) { return; }
		if (!events.length) {
			el('ceam-ghost-status').textContent = 'No call to contain just now. The unit is practising patience.';
			return;
		}
		if (animated) { streamStarted = Date.now(); lastCycle = Date.now(); }
		el('ceam-ghost-status').textContent = animated
			? 'Containment stream on call ' + String(selected + 1).padStart(2, '0') + '. Steady now.'
			: 'Animation is paused, so the chosen canister stays ringed in the lights.';
		beep(220, 0.8, 880);
	}
	el('ceam-ghost-stream').addEventListener('click', startStream);
	/*
	 * Double tap the unit too, the 0.64.1 gesture exactly: a touch
	 * or pen tap must be short and nearly still, the second within
	 * half a second and near the first, a scroll, drag or pinch
	 * clears the pair, a mouse uses dblclick, and one guard stops a
	 * browser sending both routes for the same double tap firing it
	 * twice. There is no single click or single tap handler. The
	 * button under the unit stays the primary control, and keyboard
	 * visitors keep it, which is why the canvas stays unfocusable
	 * and aria-hidden.
	 */
	function unitStream() {
		var now = Date.now();
		if (now - grabAt < 700) { return; }
		grabAt = now;
		startStream();
	}
	var unit = el('ceam-ghost-unit');
	unit.addEventListener('dblclick', function (event) {
		if (event.pointerType && event.pointerType !== 'mouse') { return; }
		event.preventDefault();
		unitStream();
	});
	unit.addEventListener('pointerdown', function (event) {
		if (event.pointerType === 'mouse') { return; }
		if (tapStart) { tapStart = null; lastTap = null; return; }
		tapStart = { id: event.pointerId, time: Date.now(), x: event.clientX, y: event.clientY };
	});
	unit.addEventListener('pointercancel', function () {
		tapStart = null; lastTap = null;
	});
	unit.addEventListener('pointerup', function (event) {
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
			unitStream();
			return;
		}
		lastTap = { time: now, x: event.clientX, y: event.clientY };
	});
	el('ceam-ghost-cycle').addEventListener('click', function () {
		cycling = !cycling && cycleSeconds > 0; lastCycle = Date.now(); setControl('ceam-ghost-cycle', cycling); beep(659);
	});
	el('ceam-ghost-animation').addEventListener('click', function () {
		animated = !animated; if (!animated) { streamStarted = 0; }
		setControl('ceam-ghost-animation', animated); draw(performance.now()); beep(587);
	});
	if (settings.sound_allowed) {
		el('ceam-ghost-sound').hidden = false;
		el('ceam-ghost-sound').addEventListener('click', function () {
			sound = !sound; setControl('ceam-ghost-sound', sound); renderFeed(); beep(784);
		});
	}
	el('ceam-ghost-fullscreen').addEventListener('click', function () {
		if (document.fullscreenElement) { document.exitFullscreen(); }
		else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
	});
	window.addEventListener('resize', function () { if (!animated) { draw(0); } });

	el('ceam-ghost-status').textContent = reduced ? 'Reduced motion respected. Animation and auto cycle are paused.' : face().lines[0];
	renderCounts(); renderCharacter(); renderMember(); renderFeed(); renderEvents(); renderTarget();
	setControl('ceam-ghost-cycle', cycling); setControl('ceam-ghost-animation', animated); setControl('ceam-ghost-sound', false);
	el('ceam-ghost-cycle').disabled = !cycleSeconds;
	clock(); window.setInterval(clock, 1000); draw(performance.now());
}());
