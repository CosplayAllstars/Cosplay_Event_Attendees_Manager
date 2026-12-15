/*
 * CEAM 0.64.1 Toy Story inspired display.
 *
 * A skin only: every event, count and group fact arrives in
 * the shared CEAM display contract printed into the document,
 * exactly as Jarvis and the Star Wars inspired console receive
 * it, and the members panel is present only where the server
 * gate allowed it. This script fetches nothing and builds every
 * node with textContent.
 *
 * The claw machine, its capsules and every other toy here are
 * original canvas and CSS code drawn for CEAM. No official
 * logo, still, character artwork or traced asset is used, and
 * the generic drawing tablet and spelling toy carry no brand.
 */
(function () {
	'use strict';

	var data = {};
	try {
		data = JSON.parse(document.getElementById('ceam-toy-data').textContent || '{}');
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
	var mode = 'cowboy';
	var statusIndex = 0;
	var clawRatio = 0.5;
	var dropStarted = 0;
	var dropDuration = 3600;
	var clawTapStart = null;
	var clawLastTap = null;
	var clawGrabAt = 0;
	var modes = {
		cowboy: {
			subtitle: 'Cowboy toy box',
			online: 'TOY BOX OPEN',
			eventsTitle: 'Round up the events',
			countsTitle: 'Toy order menu',
			feedTitle: 'Spelling toy',
			clockLabel: 'BEDROOM CLOCK',
			host: 'SHERIFF SIR REGINALD',
			code: 'ROUND-UP',
			locked: 'THE CLAW HAS THIS ONE',
			unconfirmed: 'CAPSULE UNCONFIRMED',
			lines: [
				'The toy box is open and the capsules are behaving. Mostly.',
				'Boots on, hats straight, carnival manners at the ready.',
				'Sir Reginald has been wound up and pointed at the fun.',
				'No exact date has been invented. The sheriff is firm on this.',
				'Building blocks counted. Nobody stepped on one. Yet.'
			],
			machine: { cabinet: '#c73e2e', dark: '#8e271c', trim: '#ffd94d', cream: '#fff3d6', glass: '#173f52', accent: '#ffb703' }
		},
		ranger: {
			subtitle: 'Space ranger toy box',
			online: 'SPACE TOYS READY',
			eventsTitle: 'Mission capsules',
			countsTitle: 'Ranger order screen',
			feedTitle: 'Spelling toy',
			clockLabel: 'MISSION CLOCK',
			host: 'RANGER REGGIE',
			code: 'MISSION',
			locked: 'CAPSULE SECURED BY THE CLAW',
			unconfirmed: 'CAPSULE UNCONFIRMED',
			lines: [
				'Capsules checked. Buttons polished. Snacks still unconfirmed.',
				'Sir Reginald reports the bedroom sector calm and tidy-ish.',
				'Wings are imaginary, but the carnival plans are quite real.',
				'No exact date has been invented. Mission control insists.',
				'The claw is calibrated and only slightly showing off.'
			],
			machine: { cabinet: '#f2f5f7', dark: '#5b3a9e', trim: '#39c24d', cream: '#ffffff', glass: '#17294f', accent: '#ff4747' }
		}
	};
	var capsuleColours = ['#ff4747', '#ffb703', '#2ec4b6', '#7b61c9', '#39c24d', '#ff7ab6', '#3a86ff', '#fb8500'];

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
		return [0.25, 0.5, 0.75];
	}
	function selectedRatio() {
		var shown = pageEvents();
		if (!shown.length) { return 0.5; }
		var slots = slotRatios(shown.length);
		return slots[Math.max(0, Math.min(slots.length - 1, selected - page * perPage))];
	}
	function select(index, announce) {
		if (!events.length) { return; }
		selected = ((index % events.length) + events.length) % events.length;
		page = Math.floor(selected / perPage);
		dropStarted = 0;
		renderEvents(); renderTarget();
		if (!animated) { draw(0); }
		if (announce) { beep(events[selected].state === 'unconfirmed' ? 440 : 760); }
	}
	function renderEvents() {
		var list = el('ceam-toy-event-list'); clear(list);
		if (!events.length) {
			text(list, 'p', 'No events are in the toy box at the moment.', 'ceam-toy-empty');
		}
		pageEvents().forEach(function (event, offset) {
			var index = page * perPage + offset;
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'ceam-toy-event' + (event.state === 'unconfirmed' ? ' is-unconfirmed' : '');
			button.setAttribute('aria-pressed', index === selected ? 'true' : 'false');
			var capsule = text(button, 'span', String(index + 1).padStart(2, '0'), 'ceam-toy-event-capsule');
			capsule.style.background = 'linear-gradient(180deg, #ffffff 0 46%, ' + capsuleColours[index % capsuleColours.length] + ' 47% 100%)';
			var copy = document.createElement('span'); copy.className = 'ceam-toy-event-copy';
			text(copy, 'span', face().code + ' ' + String(index + 1).padStart(2, '0') + '  ' + event.state_label, 'ceam-toy-event-code');
			text(copy, 'strong', event.title);
			text(copy, 'span', event.date_label, 'ceam-toy-event-date');
			text(copy, 'span', [event.location, event.postcode].filter(Boolean).join(', '), 'ceam-toy-event-place');
			button.appendChild(copy);
			button.addEventListener('click', function () { lastCycle = Date.now(); select(index, true); });
			list.appendChild(button);
		});
		el('ceam-toy-event-range').textContent = events.length ? events.length + ' EVENTS' : 'NO EVENTS';
		el('ceam-toy-event-page').textContent = 'Page ' + (page + 1) + ' of ' + pages();
		el('ceam-toy-events-previous').disabled = pages() < 2;
		el('ceam-toy-events-next').disabled = pages() < 2;
	}
	function countdown(event) {
		var box = el('ceam-toy-countdown'); clear(box);
		if (!event || !event.countdown_target) {
			text(box, 'p', event ? 'UNCONFIRMED. No exact date, so no countdown.' : 'Awaiting a capsule to draw.', 'ceam-toy-unconfirmed');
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
		var intel = el('ceam-toy-intel'); clear(intel);
		if (!event) {
			el('ceam-toy-lock').textContent = 'NO CAPSULE CHOSEN';
			el('ceam-toy-target-title').textContent = 'Cosplay Allstars';
			el('ceam-toy-target-meta').textContent = 'Create. Inspire. Unite.';
			countdown(null); return;
		}
		el('ceam-toy-lock').textContent = event.state === 'unconfirmed' ? face().unconfirmed : face().locked;
		el('ceam-toy-target-title').textContent = event.title;
		el('ceam-toy-target-meta').textContent = [event.date_label, event.location, event.postcode].filter(Boolean).join('  |  ');
		if (event.cover_url) {
			var image = document.createElement('img');
			image.src = event.cover_url; image.alt = ''; image.loading = 'lazy';
			intel.appendChild(image);
		}
		text(intel, 'p', 'ORDER TICKET ' + String(selected + 1).padStart(2, '0'), 'ceam-toy-ticket-head');
		var list = document.createElement('dl');
		[['Status', event.state_label], ['Date', event.date_label], ['Venue', event.location], ['Postcode', event.postcode], ['Type', event.event_type]].forEach(function (pair) {
			if (!pair[1]) { return; }
			text(list, 'dt', pair[0]); text(list, 'dd', pair[1]);
		});
		intel.appendChild(list);
		if (event.url) {
			var link = text(intel, 'a', 'View event', 'ceam-toy-link');
			link.href = event.url;
		}
		countdown(event);
	}
	function renderCounts() {
		var box = el('ceam-toy-counts'); clear(box);
		(data.counts || []).forEach(function (count) {
			var cell = document.createElement('div'); cell.className = 'ceam-toy-menu-item';
			var copy = document.createElement('div');
			text(copy, 'span', count.label); text(copy, 'small', count.detail);
			cell.appendChild(copy);
			text(cell, 'strong', count.value);
			box.appendChild(cell);
		});
		el('ceam-toy-history').textContent = data.group ? data.group.history : '';
		el('ceam-toy-motto').textContent = data.group ? data.group.motto.toUpperCase() : '';
		var growth = el('ceam-toy-growth'); clear(growth);
		var rows = data.group && Array.isArray(data.group.growth) ? data.group.growth : [];
		var maximum = Math.max.apply(null, rows.map(function (row) { return Number(row.value) || 0; }).concat([1]));
		rows.forEach(function (row) {
			var column = document.createElement('div'); column.className = 'ceam-toy-block-col';
			text(column, 'strong', row.label);
			var stack = document.createElement('span'); stack.className = 'ceam-toy-block-stack';
			stack.style.height = Math.max(6, Number(row.value) / maximum * 66) + '%';
			column.appendChild(stack);
			text(column, 'span', row.year, 'ceam-toy-block-year');
			growth.appendChild(column);
		});
	}
	function renderCharacter() {
		var box = el('ceam-toy-character'); clear(box);
		var character = data.character || {};
		if (character.image_url) {
			var image = document.createElement('img');
			image.src = character.image_url;
			image.alt = 'Sir Reginald as a wind-up toy, ' + (character.name || 'Sir Reginald Clawsworth III');
			box.appendChild(image);
		}
		var copy = document.createElement('div');
		text(copy, 'h3', character.name || '');
		text(copy, 'p', character.also_known || '', 'ceam-toy-aka');
		text(copy, 'p', character.description || '');
		var list = document.createElement('ul');
		(character.facts || []).forEach(function (fact) { text(list, 'li', fact); });
		copy.appendChild(list); box.appendChild(copy);
	}
	function renderMember() {
		if (!members.length) { return; }
		el('ceam-toy-members-panel').hidden = false;
		var member = members[memberIndex % members.length];
		var box = el('ceam-toy-member'); clear(box);
		if (member.photo_url) {
			var image = document.createElement('img');
			image.src = member.photo_url; image.alt = member.name; image.loading = 'lazy';
			box.appendChild(image);
		} else {
			text(box, 'div', 'CA', 'ceam-toy-member-placeholder');
		}
		var copy = document.createElement('div');
		var heading = text(copy, 'h3', '');
		var link = text(heading, 'a', member.name); link.href = member.url;
		if (member.favourite) { text(copy, 'p', 'Favourite cosplay: ' + member.favourite, 'ceam-toy-favourite'); }
		text(copy, 'p', member.bio || 'A Cosplay Allstars member.', 'ceam-toy-bio');
		box.appendChild(copy);
	}
	function renderFeed() {
		var feed = el('ceam-toy-feed'); clear(feed);
		var confirmed = events.filter(function (event) { return event.state === 'confirmed'; }).length;
		var unconfirmed = events.length - confirmed;
		[
			'SPELL ...... CARNIVAL',
			'TOY BOX .... ' + (mode === 'cowboy' ? 'COWBOY' : 'SPACE RANGER'),
			'CLAW ....... READY',
			'CONFIRMED .. ' + confirmed,
			'UNCONFIRMED  ' + unconfirmed,
			'MEMBERS .... ' + (members.length ? 'AUTHORISED' : 'NOT IN THIS RESPONSE'),
			'SOUND ...... ' + (sound ? 'ON' : 'OFF'),
			'DATA ....... COSPLAY ALLSTARS'
		].forEach(function (line) { text(feed, 'li', line); });
		el('ceam-toy-generated').textContent = data.generated_at ? 'Data ' + new Date(data.generated_at).toLocaleString() : '';
	}
	function setControl(id, value) {
		var button = el(id);
		button.setAttribute('aria-pressed', value ? 'true' : 'false');
		var span = button.querySelector('span');
		if (span) { span.textContent = value ? 'ON' : 'OFF'; }
	}
	function setMode(next, announce) {
		mode = modes[next] ? next : 'cowboy';
		el('ceam-toy').setAttribute('data-mode', mode);
		el('ceam-toy-mode-cowboy').setAttribute('aria-pressed', mode === 'cowboy' ? 'true' : 'false');
		el('ceam-toy-mode-ranger').setAttribute('aria-pressed', mode === 'ranger' ? 'true' : 'false');
		el('ceam-toy-subtitle').textContent = face().subtitle;
		el('ceam-toy-online-label').textContent = face().online;
		el('ceam-toy-events-title').textContent = face().eventsTitle;
		el('ceam-toy-counts-title').textContent = face().countsTitle;
		el('ceam-toy-feed-title').textContent = face().feedTitle;
		el('ceam-toy-clock-label').textContent = face().clockLabel;
		el('ceam-toy-host-name').textContent = face().host;
		statusIndex = statusIndex % face().lines.length;
		if (!reduced || announce) { el('ceam-toy-status').textContent = face().lines[statusIndex]; }
		renderEvents(); renderTarget(); renderFeed();
		if (!animated) { draw(0); }
		if (announce) { beep(mode === 'cowboy' ? 523 : 880, 0.2, mode === 'cowboy' ? 784 : 1320); }
	}
	function clock() {
		var now = new Date();
		el('ceam-toy-clock').textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
		el('ceam-toy-date').textContent = now.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).toUpperCase();
		if (events[selected] && events[selected].countdown_target) { countdown(events[selected]); }
		if (cycling && cycleSeconds && Date.now() - lastCycle >= cycleSeconds * 1000) {
			lastCycle = Date.now();
			if (events.length > 1) { select(selected + 1, false); }
			if (members.length > 1) { memberIndex = (memberIndex + 1) % members.length; renderMember(); }
			statusIndex = (statusIndex + 1) % face().lines.length;
			el('ceam-toy-status').textContent = face().lines[statusIndex];
		}
	}

	/* A fixed pile of spare capsules, so a paused machine still
	   looks full and the pile never shuffles between frames. */
	var pile = [];
	(function () {
		var seed = 20180624;
		function random() { seed = (seed * 1664525 + 1013904223) % 4294967296; return seed / 4294967296; }
		for (var row = 0; row < 3; row++) {
			for (var i = 0; i < 9; i++) {
				pile.push({
					x: 0.07 + i * 0.107 + (random() - 0.5) * 0.035 + (row % 2) * 0.03,
					y: 0.99 - row * 0.105 + (random() - 0.5) * 0.02,
					colour: capsuleColours[Math.floor(random() * capsuleColours.length)],
					tilt: (random() - 0.5) * 0.7,
					scale: 0.62 + random() * 0.16
				});
			}
		}
	}());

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
	 * The drop timeline, in one place: down, close, lift the
	 * chosen capsule, hold it in the lights, put it back gently,
	 * open, and rise. depth is 0 at rest and 1 at the capsule,
	 * and grabbed is true only while the capsule travels with
	 * the claw, so the capsule can never float on its own.
	 */
	function dropState() {
		if (!animated || !dropStarted) { return { depth: 0, open: 1, grabbed: false }; }
		var ms = Date.now() - dropStarted;
		if (ms >= dropDuration) { dropStarted = 0; return { depth: 0, open: 1, grabbed: false }; }
		if (ms < 800) { return { depth: ease(ms / 800), open: 1, grabbed: false }; }
		if (ms < 1100) { return { depth: 1, open: 1 - ease((ms - 800) / 300) * 0.78, grabbed: false }; }
		if (ms < 1900) { return { depth: 1 - ease((ms - 1100) / 800) * 0.82, open: 0.22, grabbed: true }; }
		if (ms < 2400) { return { depth: 0.18, open: 0.22, grabbed: true }; }
		if (ms < 3000) { return { depth: 0.18 + ease((ms - 2400) / 600) * 0.82, open: 0.22, grabbed: true }; }
		if (ms < 3200) { return { depth: 1, open: 0.22 + ease((ms - 3000) / 200) * 0.78, grabbed: false }; }
		return { depth: 1 - ease((ms - 3200) / 400), open: 1, grabbed: false };
	}
	/*
	 * One original two half toy capsule: clear top, coloured
	 * base, a band round the middle and a shine. Event capsules
	 * carry their number, and an unconfirmed one a question mark
	 * badge as well, never a date the contract did not give.
	 */
	function drawCapsule(ctx, x, y, r, colour, tilt, label, unconfirmed, ratio) {
		ctx.save(); ctx.translate(x, y); ctx.rotate(tilt || 0);
		ctx.save();
		ctx.beginPath(); ctx.arc(0, 0, r, 0, Math.PI * 2); ctx.clip();
		ctx.fillStyle = colour; ctx.fillRect(-r, 0, r * 2, r);
		var top = ctx.createLinearGradient(0, -r, 0, 0);
		top.addColorStop(0, 'rgba(255,255,255,.97)');
		top.addColorStop(1, 'rgba(205,232,248,.88)');
		ctx.fillStyle = top; ctx.fillRect(-r, -r, r * 2, r);
		ctx.fillStyle = 'rgba(38,50,74,.16)';
		ctx.beginPath(); ctx.ellipse(0, r * 0.62, r * 0.72, r * 0.34, 0, 0, Math.PI * 2); ctx.fill();
		ctx.restore();
		ctx.strokeStyle = 'rgba(23,35,58,.55)';
		ctx.lineWidth = Math.max(1.4, 2 * ratio);
		ctx.beginPath(); ctx.arc(0, 0, r, 0, Math.PI * 2); ctx.stroke();
		ctx.fillStyle = '#fff8e8';
		ctx.fillRect(-r, -r * 0.09, r * 2, r * 0.18);
		ctx.strokeStyle = 'rgba(23,35,58,.35)'; ctx.lineWidth = Math.max(1, ratio);
		ctx.beginPath(); ctx.moveTo(-r, -r * 0.09); ctx.lineTo(r, -r * 0.09);
		ctx.moveTo(-r, r * 0.09); ctx.lineTo(r, r * 0.09); ctx.stroke();
		ctx.fillStyle = 'rgba(255,255,255,.92)';
		ctx.beginPath(); ctx.ellipse(-r * 0.38, -r * 0.52, r * 0.20, r * 0.10, -0.6, 0, Math.PI * 2); ctx.fill();
		if (label) {
			ctx.fillStyle = '#26324a';
			ctx.font = '700 ' + Math.round(r * 0.62) + 'px Fredoka, Nunito, sans-serif';
			ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
			ctx.fillText(label, 0, r * 0.48);
		}
		if (unconfirmed) {
			ctx.fillStyle = '#ffd94d';
			ctx.strokeStyle = '#8a5a00'; ctx.lineWidth = Math.max(1.4, 2 * ratio);
			ctx.beginPath(); ctx.arc(r * 0.74, -r * 0.74, r * 0.30, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
			ctx.fillStyle = '#5c3d00';
			ctx.font = '700 ' + Math.round(r * 0.42) + 'px Fredoka, Nunito, sans-serif';
			ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
			ctx.fillText('?', r * 0.74, -r * 0.72);
		}
		ctx.restore();
	}
	/* A three finger toy claw on its cable, fingers opening and
	   closing around the chosen capsule. */
	function drawClaw(ctx, x, hubY, r, open, ratio) {
		var spread = r * (0.55 + open * 0.75);
		ctx.strokeStyle = '#39465e';
		ctx.lineCap = 'round';
		[-1, 0, 1].forEach(function (side) {
			var jointX = x + side * spread * 0.72;
			var jointY = hubY + r * (side === 0 ? 0.52 : 0.62);
			var tipX = x + side * spread * (side === 0 ? 0 : 0.62 + open * 0.28);
			var tipY = hubY + r * (side === 0 ? 1.02 : 1.28);
			ctx.lineWidth = Math.max(3, 5 * ratio);
			ctx.beginPath();
			ctx.moveTo(x, hubY + r * 0.10);
			ctx.quadraticCurveTo(x + side * spread * 0.55, hubY + r * 0.22, jointX, jointY);
			ctx.quadraticCurveTo(jointX + side * r * 0.16, jointY + r * 0.38, tipX, tipY);
			ctx.stroke();
			ctx.strokeStyle = '#aebdd2';
			ctx.lineWidth = Math.max(1.4, 2 * ratio);
			ctx.beginPath();
			ctx.moveTo(x, hubY + r * 0.10);
			ctx.quadraticCurveTo(x + side * spread * 0.55, hubY + r * 0.22, jointX, jointY);
			ctx.stroke();
			ctx.strokeStyle = '#39465e';
			ctx.fillStyle = '#d7e2f0';
			ctx.beginPath(); ctx.arc(jointX, jointY, Math.max(3, 4.5 * ratio), 0, Math.PI * 2); ctx.fill(); ctx.stroke();
		});
		var hub = ctx.createLinearGradient(x, hubY - r * 0.30, x, hubY + r * 0.30);
		hub.addColorStop(0, '#eef4fb'); hub.addColorStop(0.55, '#93a6c0'); hub.addColorStop(1, '#5a6c88');
		ctx.fillStyle = hub;
		ctx.strokeStyle = '#39465e'; ctx.lineWidth = Math.max(1.6, 2.4 * ratio);
		roundRect(ctx, x - r * 0.34, hubY - r * 0.28, r * 0.68, r * 0.52, r * 0.16); ctx.fill(); ctx.stroke();
		ctx.fillStyle = face().machine.accent;
		ctx.beginPath(); ctx.arc(x, hubY - r * 0.02, r * 0.12, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
	}
	function draw(time) {
		var canvas = el('ceam-toy-claw');
		if (!canvas) { return; }
		var ratio = fit(canvas);
		var ctx = canvas.getContext('2d');
		var w = canvas.width; var h = canvas.height;
		var t = animated ? time / 1000 : 12;
		var paint = face().machine;
		ctx.clearRect(0, 0, w, h);

		/* Cabinet, marquee, glass case and control base. Every
		   measurement is a share of the canvas, so the machine
		   stays whole at phone, tablet and wall screen widths. */
		var cabX = w * 0.035, cabY = h * 0.015, cabW = w * 0.93, cabH = h * 0.97;
		var marqueeH = h * 0.135;
		var glassX = cabX + cabW * 0.045, glassW = cabW * 0.91;
		var glassY = cabY + marqueeH + h * 0.048, glassH = h * 0.637;
		var baseY = glassY + glassH + h * 0.018;
		ctx.fillStyle = 'rgba(23,35,58,.24)';
		roundRect(ctx, cabX + 6 * ratio, cabY + 9 * ratio, cabW, cabH, 26 * ratio); ctx.fill();
		var body = ctx.createLinearGradient(cabX, cabY, cabX + cabW, cabY);
		body.addColorStop(0, paint.dark); body.addColorStop(0.12, paint.cabinet);
		body.addColorStop(0.88, paint.cabinet); body.addColorStop(1, paint.dark);
		ctx.fillStyle = body;
		ctx.strokeStyle = 'rgba(23,35,58,.65)'; ctx.lineWidth = Math.max(2, 3 * ratio);
		roundRect(ctx, cabX, cabY, cabW, cabH, 26 * ratio); ctx.fill(); ctx.stroke();
		ctx.fillStyle = paint.cream;
		roundRect(ctx, cabX + cabW * 0.035, cabY + h * 0.018, cabW * 0.93, marqueeH, 18 * ratio); ctx.fill(); ctx.stroke();
		ctx.strokeStyle = paint.trim; ctx.lineWidth = Math.max(3, 5 * ratio);
		roundRect(ctx, cabX + cabW * 0.052, cabY + h * 0.030, cabW * 0.896, marqueeH - h * 0.024, 14 * ratio); ctx.stroke();
		ctx.fillStyle = mode === 'cowboy' ? '#8e271c' : '#5b3a9e';
		ctx.font = '700 ' + Math.round(Math.min(34 * ratio, w * 0.052)) + 'px Fredoka, Nunito, sans-serif';
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		ctx.fillText('COSPLAY CAPSULES', w / 2, cabY + h * 0.018 + marqueeH / 2);
		/* Marquee bulbs, chasing while animation runs and lit
		   steady where it is paused or reduced. */
		for (var bulb = 0; bulb < 14; bulb++) {
			var bx = cabX + cabW * (0.07 + bulb * 0.066);
			[cabY + h * 0.012, cabY + marqueeH + h * 0.026].forEach(function (by, rowIndex) {
				var lit = !animated || Math.sin(t * 5 + bulb * 1.4 + rowIndex * Math.PI) > -0.15;
				ctx.fillStyle = lit ? '#ffe66d' : 'rgba(255,243,214,.45)';
				ctx.strokeStyle = 'rgba(138,90,0,.65)'; ctx.lineWidth = Math.max(1, ratio);
				ctx.shadowColor = lit ? 'rgba(255,214,64,.95)' : 'transparent';
				ctx.shadowBlur = lit ? 12 * ratio : 0;
				ctx.beginPath(); ctx.arc(bx, by, Math.max(3.5, 5.5 * ratio), 0, Math.PI * 2); ctx.fill(); ctx.stroke();
				ctx.shadowBlur = 0;
			});
		}

		var glass = ctx.createLinearGradient(0, glassY, 0, glassY + glassH);
		glass.addColorStop(0, paint.glass); glass.addColorStop(1, '#102a3a');
		ctx.fillStyle = glass;
		roundRect(ctx, glassX, glassY, glassW, glassH, 16 * ratio); ctx.fill();
		ctx.save();
		roundRect(ctx, glassX, glassY, glassW, glassH, 16 * ratio); ctx.clip();
		/* Painted clouds on the back of the case. */
		ctx.fillStyle = 'rgba(255,255,255,.13)';
		[[0.16, 0.16, 1], [0.82, 0.10, 0.8], [0.62, 0.30, 0.62], [0.08, 0.42, 0.7]].forEach(function (cloud) {
			var cx = glassX + glassW * cloud[0], cy = glassY + glassH * cloud[1], s = cloud[2] * ratio;
			ctx.beginPath();
			ctx.ellipse(cx, cy, 58 * s, 17 * s, 0, 0, Math.PI * 2);
			ctx.arc(cx - 26 * s, cy - 8 * s, 20 * s, 0, Math.PI * 2);
			ctx.arc(cx + 4 * s, cy - 16 * s, 26 * s, 0, Math.PI * 2);
			ctx.arc(cx + 32 * s, cy - 7 * s, 18 * s, 0, Math.PI * 2);
			ctx.fill();
		});
		ctx.fillStyle = 'rgba(255,217,77,.20)';
		ctx.fillRect(glassX, glassY + glassH * 0.90, glassW, glassH * 0.10);

		var r = Math.max(30 * ratio, Math.min(56 * ratio, glassW * 0.082));
		pile.forEach(function (capsule) {
			drawCapsule(ctx, glassX + glassW * capsule.x, glassY + glassH * capsule.y - r * 0.35,
				r * capsule.scale, capsule.colour, capsule.tilt, '', false, ratio);
		});

		var shown = pageEvents();
		var slots = slotRatios(Math.max(1, shown.length));
		var capsuleY = glassY + glassH - r * 1.72;
		var target = selectedRatio();
		clawRatio = animated ? clawRatio + (target - clawRatio) * 0.065 : target;
		if (Math.abs(target - clawRatio) < 0.001) { clawRatio = target; }
		var clawX = glassX + glassW * clawRatio;
		var railY = glassY + h * 0.035;
		var restY = railY + r * 0.85;
		var grabY = capsuleY - r * 0.92;
		var state = dropState();
		var hubY = restY + (grabY - restY) * state.depth;
		var sway = animated && !state.grabbed ? Math.sin(t * 1.4) * 3 * ratio * (1 - state.depth) : 0;

		/* Event capsules for this page. The chosen one is ringed
		   in the lights, and travels with the claw only while a
		   drop has actually grabbed it. */
		shown.forEach(function (event, offset) {
			var index = page * perPage + offset;
			var chosen = index === selected;
			var x = chosen && state.grabbed ? clawX : glassX + glassW * slots[offset];
			var y = chosen && state.grabbed ? hubY + r * 0.92 : capsuleY + (animated && chosen ? Math.sin(t * 2.2) * 2.5 * ratio : 0);
			if (chosen) {
				ctx.save();
				ctx.strokeStyle = 'rgba(255,230,109,' + (animated ? 0.75 + Math.sin(t * 4) * 0.25 : 1) + ')';
				ctx.lineWidth = Math.max(2.5, 4 * ratio);
				ctx.setLineDash([8 * ratio, 7 * ratio]);
				ctx.lineDashOffset = animated ? -t * 26 * ratio : 0;
				ctx.shadowColor = 'rgba(255,214,64,.95)'; ctx.shadowBlur = 16 * ratio;
				ctx.beginPath(); ctx.arc(x, y, r * 1.24, 0, Math.PI * 2); ctx.stroke();
				ctx.restore();
			}
			drawCapsule(ctx, x, y, r, capsuleColours[index % capsuleColours.length], 0,
				String(index + 1).padStart(2, '0'), event.state === 'unconfirmed', ratio);
		});

		/* Rail, carriage, cable and the claw itself, over the
		   capsules so the fingers plainly close around one. */
		ctx.strokeStyle = '#93a6c0'; ctx.lineWidth = Math.max(4, 6 * ratio); ctx.lineCap = 'round';
		ctx.beginPath(); ctx.moveTo(glassX + glassW * 0.05, railY); ctx.lineTo(glassX + glassW * 0.95, railY); ctx.stroke();
		ctx.strokeStyle = 'rgba(23,35,58,.6)'; ctx.lineWidth = Math.max(1.4, 2 * ratio);
		for (var tick = 0; tick <= 10; tick++) {
			var tx = glassX + glassW * (0.05 + tick * 0.09);
			ctx.beginPath(); ctx.moveTo(tx, railY - 7 * ratio); ctx.lineTo(tx, railY + 7 * ratio); ctx.stroke();
		}
		ctx.fillStyle = '#39465e';
		roundRect(ctx, clawX - r * 0.52, railY - r * 0.24, r * 1.04, r * 0.48, r * 0.14); ctx.fill();
		ctx.fillStyle = paint.trim;
		[-0.30, 0.30].forEach(function (offset) {
			ctx.beginPath(); ctx.arc(clawX + r * offset, railY, Math.max(4, 6 * ratio), 0, Math.PI * 2); ctx.fill();
		});
		ctx.strokeStyle = '#26324a'; ctx.lineWidth = Math.max(2, 3 * ratio);
		ctx.beginPath(); ctx.moveTo(clawX, railY + r * 0.22); ctx.lineTo(clawX + sway, hubY - r * 0.26); ctx.stroke();
		drawClaw(ctx, clawX + sway, hubY, r, state.open, ratio);

		/* Glass shine, last and faint, so nothing is hidden. */
		ctx.fillStyle = 'rgba(255,255,255,.10)';
		ctx.beginPath();
		ctx.moveTo(glassX + glassW * 0.10, glassY + glassH);
		ctx.lineTo(glassX + glassW * 0.34, glassY);
		ctx.lineTo(glassX + glassW * 0.46, glassY);
		ctx.lineTo(glassX + glassW * 0.22, glassY + glassH);
		ctx.closePath(); ctx.fill();
		ctx.fillStyle = 'rgba(255,255,255,.06)';
		ctx.beginPath();
		ctx.moveTo(glassX + glassW * 0.52, glassY + glassH);
		ctx.lineTo(glassX + glassW * 0.76, glassY);
		ctx.lineTo(glassX + glassW * 0.82, glassY);
		ctx.lineTo(glassX + glassW * 0.58, glassY + glassH);
		ctx.closePath(); ctx.fill();
		ctx.restore();
		ctx.strokeStyle = 'rgba(23,35,58,.7)'; ctx.lineWidth = Math.max(2, 3 * ratio);
		roundRect(ctx, glassX, glassY, glassW, glassH, 16 * ratio); ctx.stroke();

		/* Control base: joystick, prize chute, big button and a
		   coin slot. Drawn only; the real controls are buttons. */
		var baseH = cabY + cabH - baseY - h * 0.018;
		ctx.fillStyle = paint.cream;
		roundRect(ctx, glassX, baseY, glassW, baseH, 14 * ratio); ctx.fill(); ctx.stroke();
		var joyX = glassX + glassW * 0.15, joyBase = baseY + baseH * 0.82;
		ctx.fillStyle = '#39465e';
		ctx.beginPath(); ctx.ellipse(joyX, joyBase, r * 0.42, r * 0.14, 0, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#39465e'; ctx.lineWidth = Math.max(3, 5 * ratio);
		ctx.beginPath(); ctx.moveTo(joyX, joyBase);
		ctx.lineTo(joyX + (clawRatio - 0.5) * r * 0.7, baseY + baseH * 0.30); ctx.stroke();
		ctx.fillStyle = '#ff4747'; ctx.strokeStyle = 'rgba(23,35,58,.6)'; ctx.lineWidth = Math.max(1.6, 2.4 * ratio);
		ctx.beginPath(); ctx.arc(joyX + (clawRatio - 0.5) * r * 0.7, baseY + baseH * 0.26, r * 0.24, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
		ctx.fillStyle = '#26324a';
		roundRect(ctx, w / 2 - glassW * 0.14, baseY + baseH * 0.14, glassW * 0.28, baseH * 0.72, 10 * ratio); ctx.fill();
		ctx.fillStyle = 'rgba(255,255,255,.16)';
		roundRect(ctx, w / 2 - glassW * 0.115, baseY + baseH * 0.24, glassW * 0.23, baseH * 0.42, 8 * ratio); ctx.fill();
		ctx.fillStyle = '#fff3d6';
		ctx.font = '700 ' + Math.round(Math.max(9 * ratio, Math.min(13 * ratio, w * 0.018))) + 'px Fredoka, Nunito, sans-serif';
		ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
		ctx.fillText('PRIZES', w / 2, baseY + baseH * 0.76);
		var buttonX = glassX + glassW * 0.80, buttonY = baseY + baseH * 0.48;
		ctx.fillStyle = 'rgba(23,35,58,.28)';
		ctx.beginPath(); ctx.ellipse(buttonX, buttonY + r * 0.10, r * 0.38, r * 0.30, 0, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = state.depth > 0 ? '#d92f2f' : '#ff4747';
		ctx.strokeStyle = 'rgba(23,35,58,.65)';
		ctx.beginPath(); ctx.ellipse(buttonX, buttonY + (state.depth > 0 ? r * 0.05 : 0), r * 0.36, r * 0.29, 0, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
		ctx.fillStyle = 'rgba(255,255,255,.75)';
		ctx.beginPath(); ctx.ellipse(buttonX - r * 0.12, buttonY - r * 0.10, r * 0.13, r * 0.07, -0.5, 0, Math.PI * 2); ctx.fill();
		ctx.fillStyle = '#93a6c0';
		roundRect(ctx, glassX + glassW * 0.92, baseY + baseH * 0.20, glassW * 0.045, baseH * 0.58, 6 * ratio); ctx.fill();
		ctx.fillStyle = '#26324a';
		ctx.fillRect(glassX + glassW * 0.938, baseY + baseH * 0.28, Math.max(2, 3 * ratio), baseH * 0.30);

		if (animated) { window.requestAnimationFrame(draw); }
	}

	el('ceam-toy-events-previous').addEventListener('click', function () {
		page = (page - 1 + pages()) % pages(); selected = page * perPage; dropStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(587);
	});
	el('ceam-toy-events-next').addEventListener('click', function () {
		page = (page + 1) % pages(); selected = page * perPage; dropStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(659);
	});
	el('ceam-toy-member-next').addEventListener('click', function () {
		if (members.length) { memberIndex = (memberIndex + 1) % members.length; renderMember(); beep(784); }
	});
	el('ceam-toy-mode-cowboy').addEventListener('click', function () { setMode('cowboy', true); });
	el('ceam-toy-mode-ranger').addEventListener('click', function () { setMode('ranger', true); });
	/*
	 * One drop, however it is asked for. The Drop the Claw
	 * button stays in the toy box controls, exactly where it
	 * was, and a double tap or double click on the machine
	 * itself calls this same function, so the two can never
	 * drift apart. A grab already running is left to finish
	 * rather than restarted, no events and a paused or reduced
	 * motion console answer in words, and a real drop resets
	 * the auto cycle timer, like choosing an event does, so the
	 * cycle does not change the capsule mid grab at the usual
	 * setting.
	 */
	function dropClaw() {
		if (animated && dropStarted && Date.now() - dropStarted < dropDuration) { return; }
		if (!events.length) {
			el('ceam-toy-status').textContent = 'No capsule to grab just now. The claw is practising patience.';
			return;
		}
		if (animated) { dropStarted = Date.now(); clawRatio = selectedRatio(); lastCycle = Date.now(); }
		el('ceam-toy-status').textContent = animated
			? 'Down goes the claw for capsule ' + String(selected + 1).padStart(2, '0') + '.'
			: 'Animation is paused, so the chosen capsule stays ringed in the lights.';
		beep(880, 0.7, 440);
	}
	el('ceam-toy-drop').addEventListener('click', dropClaw);
	/*
	 * Double tap the machine (0.64.1). On a phone the button is
	 * a long scroll from the machine, and by the time a visitor
	 * scrolls back the grab is over, so the machine itself
	 * takes a double tap, and a double click with a mouse.
	 * There is deliberately no single click or single tap
	 * handler: one tap, on a capsule or anywhere else on the
	 * machine, does nothing at all.
	 *
	 * A touch or pen tap must be short and nearly still, and the
	 * second must land within half a second and near the first.
	 * A scroll, drag or pinch clears the pair: the browser
	 * either cancels the pointer when it takes the gesture over
	 * for scrolling, or the pointer travels too far to be a tap,
	 * and a second finger clears it too. The canvas keeps
	 * touch-action manipulation in the stylesheet, so the page
	 * still scrolls and pinches as normal and only the double
	 * tap zoom is given up on the machine itself.
	 *
	 * One guard stops a double firing where a browser sends
	 * both the custom touch pair and a dblclick for the same
	 * double tap, and a dblclick that names a touch or pen
	 * pointer is left to the tap pair. Keyboard visitors keep
	 * the real button, which is why the canvas itself stays
	 * unfocusable and aria-hidden.
	 */
	function machineGrab() {
		var now = Date.now();
		if (now - clawGrabAt < 700) { return; }
		clawGrabAt = now;
		dropClaw();
	}
	var clawMachine = el('ceam-toy-claw');
	clawMachine.addEventListener('dblclick', function (event) {
		if (event.pointerType && event.pointerType !== 'mouse') { return; }
		event.preventDefault();
		machineGrab();
	});
	clawMachine.addEventListener('pointerdown', function (event) {
		if (event.pointerType === 'mouse') { return; }
		if (clawTapStart) { clawTapStart = null; clawLastTap = null; return; }
		clawTapStart = { id: event.pointerId, time: Date.now(), x: event.clientX, y: event.clientY };
	});
	clawMachine.addEventListener('pointercancel', function () {
		clawTapStart = null; clawLastTap = null;
	});
	clawMachine.addEventListener('pointerup', function (event) {
		if (event.pointerType === 'mouse' || !clawTapStart || event.pointerId !== clawTapStart.id) { return; }
		var now = Date.now();
		var travelled = Math.hypot(event.clientX - clawTapStart.x, event.clientY - clawTapStart.y);
		var held = now - clawTapStart.time;
		clawTapStart = null;
		if (held > 500 || travelled > 24) { clawLastTap = null; return; }
		if (clawLastTap && now - clawLastTap.time <= 500 &&
			Math.hypot(event.clientX - clawLastTap.x, event.clientY - clawLastTap.y) <= 60) {
			clawLastTap = null;
			event.preventDefault();
			machineGrab();
			return;
		}
		clawLastTap = { time: now, x: event.clientX, y: event.clientY };
	});
	el('ceam-toy-cycle').addEventListener('click', function () {
		cycling = !cycling && cycleSeconds > 0; lastCycle = Date.now(); setControl('ceam-toy-cycle', cycling); beep(659);
	});
	el('ceam-toy-animation').addEventListener('click', function () {
		animated = !animated; if (!animated) { dropStarted = 0; }
		setControl('ceam-toy-animation', animated); draw(performance.now()); beep(587);
	});
	if (settings.sound_allowed) {
		el('ceam-toy-sound').hidden = false;
		el('ceam-toy-sound').addEventListener('click', function () {
			sound = !sound; setControl('ceam-toy-sound', sound); renderFeed(); beep(784);
		});
	}
	el('ceam-toy-fullscreen').addEventListener('click', function () {
		if (document.fullscreenElement) { document.exitFullscreen(); }
		else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
	});
	window.addEventListener('resize', function () { if (!animated) { draw(0); } });

	el('ceam-toy-status').textContent = reduced ? 'Reduced motion respected. Animation and auto cycle are paused.' : face().lines[0];
	renderCounts(); renderCharacter(); renderMember(); renderFeed(); renderEvents(); renderTarget();
	setControl('ceam-toy-cycle', cycling); setControl('ceam-toy-animation', animated); setControl('ceam-toy-sound', false);
	el('ceam-toy-cycle').disabled = !cycleSeconds;
	clock(); window.setInterval(clock, 1000); draw(performance.now());
}());
