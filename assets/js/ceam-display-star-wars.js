/*
 * CEAM 0.63.0 Star Wars inspired display.
 *
 * A skin only: every event, count and group fact arrives in
 * the shared CEAM display contract printed into the document,
 * exactly as Jarvis receives it, and the members panel is
 * present only where the server gate allowed it. This script
 * fetches nothing and builds every node with textContent.
 *
 * The radar fighters are original twin panel and four wing
 * outlines drawn in canvas code for CEAM. No official logo,
 * still, artwork or traced asset is used anywhere.
 */
(function () {
	'use strict';

	var data = {};
	try {
		data = JSON.parse(document.getElementById('ceam-sw-data').textContent || '{}');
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
	var jumpUntil = 0;
	var lastCycle = Date.now();
	var faction = 'rebel';
	var statusIndex = 0;
	var factions = {
		rebel: {
			subtitle: 'Rebel mission computer',
			online: 'TARGETING COMPUTER ONLINE',
			eventsTitle: 'Mission targets',
			countsTitle: 'Fleet intel',
			feedTitle: 'Droid feed',
			clockLabel: 'MISSION CLOCK',
			droid: 'R2-ALLSTARS',
			code: 'MISSION',
			locked: 'TARGET LOCKED. STAY ON TARGET.',
			unconfirmed: 'TARGET UNCONFIRMED',
			accent: '255,138,30',
			lines: [
				'Beep boop. All missions are looking splendid.',
				'Stay on target. Tea remains unconfirmed.',
				'Two fighters on the scope, and both are friendly.',
				'Worthing coordinates held. Costumes at maximum charm.',
				'No exact date has been invented. The droid is firm on this.'
			]
		},
		imperial: {
			subtitle: 'Imperial operations console',
			online: 'OPERATIONS CONSOLE ONLINE',
			eventsTitle: 'Operations targets',
			countsTitle: 'Imperial intel',
			feedTitle: 'Probe droid feed',
			clockLabel: 'OPERATIONS CLOCK',
			droid: 'PROBE ALLSTARS-1',
			code: 'OPERATION',
			locked: 'TARGET LOCKED. PROCEED.',
			unconfirmed: 'TARGET UNCONFIRMED',
			accent: '255,59,48',
			lines: [
				'Operations nominal. The carnival will be attended.',
				'Two fighters on the scope. Neither has filed a form.',
				'Mr No Stripe reports no stripes. Again.',
				'Worthing coordinates held. Resistance is mostly biscuits.',
				'No exact date has been invented. Even the Empire waits.'
			]
		}
	};

	function el(id) { return document.getElementById(id); }
	function face() { return factions[faction]; }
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
			oscillator.type = 'square';
			oscillator.frequency.setValueAtTime(frequency || 740, audio.currentTime);
			if (slideTo) { oscillator.frequency.exponentialRampToValueAtTime(slideTo, audio.currentTime + length); }
			gain.gain.setValueAtTime(0.022, audio.currentTime);
			gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + length);
			oscillator.connect(gain); gain.connect(audio.destination);
			oscillator.start(); oscillator.stop(audio.currentTime + length + 0.02);
		} catch (error) { sound = false; }
	}
	function pages() { return Math.max(1, Math.ceil(events.length / perPage)); }
	function select(index, announce) {
		if (!events.length) { return; }
		selected = ((index % events.length) + events.length) % events.length;
		page = Math.floor(selected / perPage);
		renderEvents(); renderTarget();
		if (announce) { beep(events[selected].state === 'unconfirmed' ? 460 : 880); }
	}
	function renderEvents() {
		var list = el('ceam-sw-event-list'); clear(list);
		if (!events.length) {
			text(list, 'p', 'No events are on the display at the moment.', 'ceam-sw-empty');
		}
		events.slice(page * perPage, page * perPage + perPage).forEach(function (event, offset) {
			var index = page * perPage + offset;
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'ceam-sw-event' + (event.state === 'unconfirmed' ? ' is-unconfirmed' : '');
			button.setAttribute('aria-pressed', index === selected ? 'true' : 'false');
			text(button, 'span', face().code + ' ' + String(index + 1).padStart(2, '0') + '  ' + event.state_label, 'ceam-sw-event-code');
			text(button, 'strong', event.title);
			text(button, 'span', event.date_label, 'ceam-sw-event-date');
			text(button, 'span', [event.location, event.postcode].filter(Boolean).join(', '), 'ceam-sw-event-place');
			button.addEventListener('click', function () { lastCycle = Date.now(); select(index, true); });
			list.appendChild(button);
		});
		el('ceam-sw-event-range').textContent = events.length ? events.length + ' EVENTS' : 'NO EVENTS';
		el('ceam-sw-event-page').textContent = 'Page ' + (page + 1) + ' of ' + pages();
		el('ceam-sw-events-previous').disabled = pages() < 2;
		el('ceam-sw-events-next').disabled = pages() < 2;
	}
	function countdown(event) {
		var box = el('ceam-sw-countdown'); clear(box);
		if (!event || !event.countdown_target) {
			text(box, 'p', event ? 'UNCONFIRMED. No exact date, so no countdown.' : 'Awaiting a mission target.', 'ceam-sw-unconfirmed');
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
		var intel = el('ceam-sw-intel'); clear(intel);
		if (!event) {
			el('ceam-sw-lock').textContent = 'NO TARGET';
			el('ceam-sw-target-title').textContent = 'Cosplay Allstars';
			el('ceam-sw-target-meta').textContent = 'Create. Inspire. Unite.';
			countdown(null); return;
		}
		el('ceam-sw-lock').textContent = event.state === 'unconfirmed' ? face().unconfirmed : face().locked;
		el('ceam-sw-target-title').textContent = event.title;
		el('ceam-sw-target-meta').textContent = [event.date_label, event.location, event.postcode].filter(Boolean).join('  |  ');
		if (event.cover_url) {
			var image = document.createElement('img');
			image.src = event.cover_url; image.alt = ''; image.loading = 'lazy';
			intel.appendChild(image);
		}
		var list = document.createElement('dl');
		[['Status', event.state_label], ['Date', event.date_label], ['Venue', event.location], ['Postcode', event.postcode], ['Type', event.event_type]].forEach(function (pair) {
			if (!pair[1]) { return; }
			text(list, 'dt', pair[0]); text(list, 'dd', pair[1]);
		});
		intel.appendChild(list);
		if (event.url) {
			var link = text(intel, 'a', 'View event', 'ceam-sw-link');
			link.href = event.url;
		}
		countdown(event);
	}
	function renderCounts() {
		var box = el('ceam-sw-counts'); clear(box);
		(data.counts || []).forEach(function (count) {
			var cell = document.createElement('div');
			text(cell, 'strong', count.value); text(cell, 'span', count.label); text(cell, 'small', count.detail);
			box.appendChild(cell);
		});
		el('ceam-sw-history').textContent = data.group ? data.group.history : '';
		el('ceam-sw-motto').textContent = data.group ? data.group.motto.toUpperCase() : '';
		var growth = el('ceam-sw-growth'); clear(growth);
		var rows = data.group && Array.isArray(data.group.growth) ? data.group.growth : [];
		var maximum = Math.max.apply(null, rows.map(function (row) { return Number(row.value) || 0; }).concat([1]));
		rows.forEach(function (row) {
			var line = document.createElement('div'); line.className = 'ceam-sw-bar';
			text(line, 'span', row.year);
			var track = document.createElement('span'); track.className = 'ceam-sw-track';
			var fill = document.createElement('span'); fill.style.width = Math.max(3, Number(row.value) / maximum * 100) + '%';
			track.appendChild(fill); line.appendChild(track); text(line, 'strong', row.label);
			growth.appendChild(line);
		});
	}
	function renderCharacter() {
		var box = el('ceam-sw-character'); clear(box);
		var character = data.character || {};
		if (character.image_url) {
			var image = document.createElement('img');
			image.src = character.image_url;
			image.alt = 'Hologram of ' + (character.name || 'Mr No Stripe');
			box.appendChild(image);
		}
		var copy = document.createElement('div');
		text(copy, 'h3', character.name || '');
		text(copy, 'p', character.also_known || '', 'ceam-sw-aka');
		text(copy, 'p', character.description || '');
		var list = document.createElement('ul');
		(character.facts || []).forEach(function (fact) { text(list, 'li', fact); });
		copy.appendChild(list); box.appendChild(copy);
	}
	function renderMember() {
		if (!members.length) { return; }
		el('ceam-sw-members-panel').hidden = false;
		var member = members[memberIndex % members.length];
		var box = el('ceam-sw-member'); clear(box);
		if (member.photo_url) {
			var image = document.createElement('img');
			image.src = member.photo_url; image.alt = member.name; image.loading = 'lazy';
			box.appendChild(image);
		} else {
			text(box, 'div', 'CA', 'ceam-sw-member-placeholder');
		}
		var copy = document.createElement('div');
		var heading = text(copy, 'h3', '');
		var link = text(heading, 'a', member.name); link.href = member.url;
		if (member.favourite) { text(copy, 'p', 'Favourite cosplay: ' + member.favourite, 'ceam-sw-favourite'); }
		text(copy, 'p', member.bio || 'A Cosplay Allstars member.', 'ceam-sw-bio');
		box.appendChild(copy);
	}
	function renderFeed() {
		var feed = el('ceam-sw-feed'); clear(feed);
		var confirmed = events.filter(function (event) { return event.state === 'confirmed'; }).length;
		var unconfirmed = events.length - confirmed;
		[
			'CONSOLE ......... ' + (faction === 'rebel' ? 'REBEL ORANGE' : 'IMPERIAL RED'),
			'RADAR ........... 3 CONTACTS',
			'CONFIRMED ....... ' + confirmed,
			'UNCONFIRMED ..... ' + unconfirmed,
			'MEMBER PANEL .... ' + (members.length ? 'AUTHORISED' : 'NOT IN THIS RESPONSE'),
			'SOUND ........... ' + (sound ? 'ON' : 'OFF'),
			'DATA SOURCE ..... COSPLAY ALLSTARS'
		].forEach(function (line) { text(feed, 'li', line); });
		el('ceam-sw-generated').textContent = data.generated_at ? 'Data ' + new Date(data.generated_at).toLocaleString() : '';
	}
	function setControl(id, value) {
		var button = el(id);
		button.setAttribute('aria-pressed', value ? 'true' : 'false');
		var span = button.querySelector('span');
		if (span) { span.textContent = value ? 'ON' : 'OFF'; }
	}
	function setFaction(next, announce) {
		faction = factions[next] ? next : 'rebel';
		el('ceam-sw').setAttribute('data-faction', faction);
		el('ceam-sw-faction-rebel').setAttribute('aria-pressed', faction === 'rebel' ? 'true' : 'false');
		el('ceam-sw-faction-imperial').setAttribute('aria-pressed', faction === 'imperial' ? 'true' : 'false');
		el('ceam-sw-subtitle').textContent = face().subtitle;
		el('ceam-sw-online-label').textContent = face().online;
		el('ceam-sw-events-title').textContent = face().eventsTitle;
		el('ceam-sw-counts-title').textContent = face().countsTitle;
		el('ceam-sw-feed-title').textContent = face().feedTitle;
		el('ceam-sw-clock-label').textContent = face().clockLabel;
		el('ceam-sw-droid-name').textContent = face().droid;
		statusIndex = statusIndex % face().lines.length;
		if (!reduced || announce) { el('ceam-sw-status').textContent = face().lines[statusIndex]; }
		renderEvents(); renderTarget(); renderFeed();
		if (!animated) { draw(0); }
		if (announce) { beep(faction === 'rebel' ? 880 : 220, 0.22); }
	}
	function clock() {
		var now = new Date();
		el('ceam-sw-clock').textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
		el('ceam-sw-date').textContent = now.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).toUpperCase();
		if (events[selected] && events[selected].countdown_target) { countdown(events[selected]); }
		if (cycling && cycleSeconds && Date.now() - lastCycle >= cycleSeconds * 1000) {
			lastCycle = Date.now();
			if (events.length > 1) { select(selected + 1, false); }
			if (members.length > 1) { memberIndex = (memberIndex + 1) % members.length; renderMember(); }
			statusIndex = (statusIndex + 1) % face().lines.length;
			el('ceam-sw-status').textContent = face().lines[statusIndex];
		}
	}

	/* A fixed starfield, so a paused console still looks like
	   space and a lightspeed jump has something to stretch. */
	var stars = [];
	(function () {
		var seed = 20180624;
		function random() { seed = (seed * 1664525 + 1013904223) % 4294967296; return seed / 4294967296; }
		for (var i = 0; i < 190; i++) {
			stars.push({ x: random(), y: random(), size: 0.6 + random() * 1.7, twinkle: random() * Math.PI * 2 });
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
	function polygon(ctx, points) {
		ctx.beginPath();
		points.forEach(function (point, index) {
			if (index === 0) { ctx.moveTo(point[0], point[1]); } else { ctx.lineTo(point[0], point[1]); }
		});
		ctx.closePath();
	}
	/*
	 * Original twin panel fighter outline, front on: two tall
	 * hexagonal solar panels, struts and a round cockpit ball.
	 * width is the whole craft, so the radar can ask for a
	 * silhouette nobody has to squint at.
	 */
	function drawTwinPanelFighter(ctx, x, y, width, angle, colour, alpha, ratio) {
		var w = width;
		ctx.save(); ctx.translate(x, y); ctx.rotate(angle);
		ctx.strokeStyle = 'rgba(' + colour + ',' + alpha + ')';
		ctx.fillStyle = 'rgba(' + colour + ',.14)';
		ctx.lineWidth = Math.max(1.6, 2.2 * ratio);
		ctx.shadowColor = 'rgba(' + colour + ',.9)';
		ctx.shadowBlur = 10 * ratio;
		[-1, 1].forEach(function (side) {
			var px = side * w * 0.38;
			polygon(ctx, [
				[px - w * 0.10, -w * 0.30], [px, -w * 0.42], [px + w * 0.10, -w * 0.30],
				[px + w * 0.10, w * 0.30], [px, w * 0.42], [px - w * 0.10, w * 0.30]
			]);
			ctx.fill(); ctx.stroke();
			ctx.beginPath();
			ctx.moveTo(px, -w * 0.42); ctx.lineTo(px, w * 0.42);
			ctx.moveTo(px - w * 0.10, -w * 0.14); ctx.lineTo(px + w * 0.10, -w * 0.14);
			ctx.moveTo(px - w * 0.10, w * 0.14); ctx.lineTo(px + w * 0.10, w * 0.14);
			ctx.moveTo(side * w * 0.13, -w * 0.045); ctx.lineTo(px - side * w * 0.10, -w * 0.045);
			ctx.moveTo(side * w * 0.13, w * 0.045); ctx.lineTo(px - side * w * 0.10, w * 0.045);
			ctx.stroke();
		});
		ctx.beginPath(); ctx.arc(0, 0, w * 0.155, 0, Math.PI * 2); ctx.fill(); ctx.stroke();
		ctx.beginPath(); ctx.arc(0, 0, w * 0.082, 0, Math.PI * 2); ctx.stroke();
		ctx.beginPath();
		ctx.moveTo(-w * 0.155, 0); ctx.lineTo(w * 0.155, 0);
		ctx.moveTo(0, -w * 0.155); ctx.lineTo(0, w * 0.155);
		ctx.stroke();
		ctx.restore();
	}
	/*
	 * Original four wing fighter outline, from above: a long
	 * nose, a cockpit, four wings in two swept pairs and an
	 * engine at each wing root.
	 */
	function drawFourWingFighter(ctx, x, y, width, angle, colour, alpha, ratio) {
		var w = width;
		ctx.save(); ctx.translate(x, y); ctx.rotate(angle);
		ctx.strokeStyle = 'rgba(' + colour + ',' + alpha + ')';
		ctx.fillStyle = 'rgba(' + colour + ',.14)';
		ctx.lineWidth = Math.max(1.6, 2.2 * ratio);
		ctx.shadowColor = 'rgba(' + colour + ',.9)';
		ctx.shadowBlur = 10 * ratio;
		[-1, 1].forEach(function (side) {
			[0, 1].forEach(function (pair) {
				var root = w * (pair ? 0.20 : 0.05);
				var tip = w * (pair ? 0.42 : 0.24);
				polygon(ctx, [
					[side * w * 0.055, root - w * 0.05],
					[side * w * 0.50, tip - w * 0.035],
					[side * w * 0.50, tip + w * 0.035],
					[side * w * 0.055, root + w * 0.07]
				]);
				ctx.fill(); ctx.stroke();
				ctx.beginPath();
				ctx.moveTo(side * w * 0.50, tip);
				ctx.lineTo(side * w * 0.56, tip - w * 0.10);
				ctx.stroke();
				ctx.beginPath(); ctx.arc(side * w * 0.11, root + w * 0.01, w * 0.045, 0, Math.PI * 2); ctx.stroke();
			});
		});
		polygon(ctx, [
			[0, -w * 0.56], [w * 0.045, -w * 0.22], [w * 0.085, w * 0.05],
			[w * 0.075, w * 0.38], [-w * 0.075, w * 0.38], [-w * 0.085, w * 0.05],
			[-w * 0.045, -w * 0.22]
		]);
		ctx.fill(); ctx.stroke();
		polygon(ctx, [[0, -w * 0.14], [w * 0.055, w * 0.02], [w * 0.04, w * 0.13], [-w * 0.04, w * 0.13], [-w * 0.055, w * 0.02]]);
		ctx.stroke();
		ctx.beginPath();
		ctx.moveTo(0, -w * 0.56); ctx.lineTo(0, -w * 0.18);
		ctx.moveTo(-w * 0.075, w * 0.30); ctx.lineTo(w * 0.075, w * 0.30);
		ctx.stroke();
		ctx.restore();
	}
	function drawContact(ctx, kind, x, y, width, angle, colour, t, phase, label, ratio) {
		/* The outline breathes and a beacon blinks, but the
		   silhouette itself never drops below clear sight. */
		var alpha = 0.82 + Math.sin(t * 2.4 + phase) * 0.18;
		ctx.save();
		ctx.strokeStyle = 'rgba(' + colour + ',.45)';
		ctx.lineWidth = Math.max(1, 1.2 * ratio);
		ctx.setLineDash([5 * ratio, 6 * ratio]);
		ctx.beginPath(); ctx.arc(x, y, width * 0.66, 0, Math.PI * 2); ctx.stroke();
		ctx.restore();
		if (kind === 'twin') { drawTwinPanelFighter(ctx, x, y, width, angle, colour, alpha, ratio); }
		else { drawFourWingFighter(ctx, x, y, width, angle, colour, alpha, ratio); }
		if (Math.sin(t * 4 + phase) > 0.15) {
			ctx.fillStyle = 'rgba(' + colour + ',1)';
			ctx.beginPath(); ctx.arc(x + width * 0.66, y - width * 0.20, 3.2 * ratio, 0, Math.PI * 2); ctx.fill();
		}
		if (label) {
			ctx.fillStyle = 'rgba(' + colour + ',.95)';
			ctx.font = Math.max(9, 10 * ratio) + 'px "Share Tech Mono", monospace';
			ctx.textAlign = 'center';
			ctx.fillText(label, x, y + width * 0.82);
		}
	}
	function draw(time) {
		var canvas = el('ceam-sw-radar');
		if (!canvas) { return; }
		var ratio = fit(canvas);
		var ctx = canvas.getContext('2d');
		var w = canvas.width; var h = canvas.height;
		var cx = w / 2; var cy = h * 0.44;
		var radius = Math.min(w, h) * 0.375;
		var t = animated ? time / 1000 : 14;
		var accent = face().accent;
		var jumping = animated && Date.now() < jumpUntil;
		var jump = jumping ? Math.min(1, (2600 - (jumpUntil - Date.now())) / 500) : 0;
		ctx.clearRect(0, 0, w, h);

		/* Starfield, stretched into lightspeed streaks on a jump. */
		stars.forEach(function (star) {
			var sx = star.x * w; var sy = star.y * h;
			var glow = 0.35 + (Math.sin(t * 1.6 + star.twinkle) + 1) * 0.3;
			if (jumping) {
				var dx = sx - cx; var dy = sy - cy;
				var length = 0.08 + jump * 0.5;
				ctx.strokeStyle = 'rgba(190,225,255,' + (0.35 + jump * 0.6) + ')';
				ctx.lineWidth = Math.max(1, star.size * ratio * 0.8);
				ctx.beginPath();
				ctx.moveTo(cx + dx * (1 - length), cy + dy * (1 - length));
				ctx.lineTo(cx + dx * (1 + jump * 0.25), cy + dy * (1 + jump * 0.25));
				ctx.stroke();
			} else {
				ctx.fillStyle = 'rgba(220,238,255,' + glow + ')';
				ctx.beginPath(); ctx.arc(sx, sy, star.size * ratio * 0.7, 0, Math.PI * 2); ctx.fill();
			}
		});

		/* Trench run floor: rails to a vanishing point and
		   rungs rolling towards the viewer. */
		ctx.strokeStyle = 'rgba(' + accent + ',.34)';
		ctx.lineWidth = Math.max(1, 1.4 * ratio);
		[-1, -0.55, 0.55, 1].forEach(function (spread) {
			ctx.beginPath();
			ctx.moveTo(cx + spread * radius * 0.16, cy + radius * 0.72);
			ctx.lineTo(cx + spread * w * 0.62, h);
			ctx.stroke();
		});
		for (var rung = 0; rung < 7; rung++) {
			var progress = ((rung / 7) + (t * 0.14) % (1 / 7)) % 1;
			var depth = progress * progress;
			var ry = cy + radius * 0.72 + (h - cy - radius * 0.72) * depth;
			var half = radius * 0.16 + (w * 0.62 - radius * 0.16) * depth;
			ctx.strokeStyle = 'rgba(' + accent + ',' + (0.10 + depth * 0.34) + ')';
			ctx.beginPath(); ctx.moveTo(cx - half, ry); ctx.lineTo(cx + half, ry); ctx.stroke();
		}

		/* Radar scope. */
		var scope = ctx.createRadialGradient(cx, cy, 0, cx, cy, radius);
		scope.addColorStop(0, 'rgba(' + accent + ',.13)');
		scope.addColorStop(0.75, 'rgba(2,8,18,.62)');
		scope.addColorStop(1, 'rgba(2,8,18,.86)');
		ctx.fillStyle = scope;
		ctx.beginPath(); ctx.arc(cx, cy, radius, 0, Math.PI * 2); ctx.fill();
		[1, 0.75, 0.5, 0.25].forEach(function (scale, index) {
			ctx.strokeStyle = 'rgba(' + accent + ',' + (index === 0 ? 0.95 : 0.38) + ')';
			ctx.lineWidth = (index === 0 ? 2.4 : 1.2) * ratio;
			ctx.beginPath(); ctx.arc(cx, cy, radius * scale, 0, Math.PI * 2); ctx.stroke();
		});
		ctx.strokeStyle = 'rgba(' + accent + ',.30)';
		ctx.lineWidth = Math.max(1, ratio);
		for (var spoke = 0; spoke < 12; spoke++) {
			var a = spoke / 12 * Math.PI * 2;
			ctx.beginPath();
			ctx.moveTo(cx + Math.cos(a) * radius * 0.25, cy + Math.sin(a) * radius * 0.25);
			ctx.lineTo(cx + Math.cos(a) * radius, cy + Math.sin(a) * radius);
			ctx.stroke();
		}
		var sweep = t * 0.85;
		if (ctx.createConicGradient) {
			var gradient = ctx.createConicGradient(sweep, cx, cy);
			gradient.addColorStop(0, 'rgba(' + accent + ',.30)');
			gradient.addColorStop(0.14, 'rgba(' + accent + ',0)');
			gradient.addColorStop(1, 'rgba(' + accent + ',0)');
			ctx.fillStyle = gradient;
			ctx.beginPath(); ctx.arc(cx, cy, radius, 0, Math.PI * 2); ctx.fill();
		}
		ctx.strokeStyle = 'rgba(' + accent + ',.95)';
		ctx.lineWidth = 2 * ratio;
		ctx.beginPath(); ctx.moveTo(cx, cy); ctx.lineTo(cx + Math.cos(sweep) * radius, cy + Math.sin(sweep) * radius); ctx.stroke();

		/* Targeting reticle at the centre of the scope. */
		ctx.save(); ctx.translate(cx, cy); ctx.rotate(Math.sin(t * 0.5) * 0.08);
		ctx.strokeStyle = 'rgba(120,255,190,.92)';
		ctx.lineWidth = 2 * ratio;
		var box = radius * 0.16;
		[[-1, -1], [1, -1], [1, 1], [-1, 1]].forEach(function (corner) {
			ctx.beginPath();
			ctx.moveTo(corner[0] * box, corner[1] * box * 0.45);
			ctx.lineTo(corner[0] * box, corner[1] * box);
			ctx.lineTo(corner[0] * box * 0.45, corner[1] * box);
			ctx.stroke();
		});
		ctx.beginPath();
		ctx.moveTo(-box * 0.35, 0); ctx.lineTo(box * 0.35, 0);
		ctx.moveTo(0, -box * 0.35); ctx.lineTo(0, box * 0.35);
		ctx.stroke();
		ctx.restore();

		/* The contacts Simon asked for: large, labelled, moving
		   and blinking, never tiny dots. Drift stays inside the
		   scope at every width because it is all in radii. */
		var large = Math.max(60 * ratio, Math.min(124 * ratio, radius * 0.48));
		var small = large * 0.62;
		drawContact(ctx, 'twin',
			cx - radius * 0.46 + Math.sin(t * 0.32) * radius * 0.08,
			cy - radius * 0.30 + Math.cos(t * 0.26) * radius * 0.08,
			large, Math.sin(t * 0.4) * 0.14, '255,75,62', t, 0, 'TWIN PANEL', ratio);
		drawContact(ctx, 'four',
			cx + radius * 0.44 + Math.cos(t * 0.28 + 1.7) * radius * 0.08,
			cy + radius * 0.28 + Math.sin(t * 0.36 + 0.6) * radius * 0.08,
			large, -0.5 + Math.sin(t * 0.34) * 0.18, '255,176,32', t, 2.1, 'FOUR WING', ratio);
		drawContact(ctx, 'twin',
			cx + radius * 0.52 + Math.sin(t * 0.22 + 4) * radius * 0.07,
			cy - radius * 0.48 + Math.cos(t * 0.3 + 2) * radius * 0.07,
			small, Math.cos(t * 0.3) * 0.12, '255,75,62', t, 4.2, '', ratio);

		if (animated) { window.requestAnimationFrame(draw); }
	}

	el('ceam-sw-events-previous').addEventListener('click', function () {
		page = (page - 1 + pages()) % pages(); selected = page * perPage; lastCycle = Date.now(); renderEvents(); renderTarget(); beep(620);
	});
	el('ceam-sw-events-next').addEventListener('click', function () {
		page = (page + 1) % pages(); selected = page * perPage; lastCycle = Date.now(); renderEvents(); renderTarget(); beep(720);
	});
	el('ceam-sw-member-next').addEventListener('click', function () {
		if (members.length) { memberIndex = (memberIndex + 1) % members.length; renderMember(); beep(880); }
	});
	el('ceam-sw-faction-rebel').addEventListener('click', function () { setFaction('rebel', true); });
	el('ceam-sw-faction-imperial').addEventListener('click', function () { setFaction('imperial', true); });
	el('ceam-sw-punch').addEventListener('click', function () {
		if (animated) { jumpUntil = Date.now() + 2600; }
		el('ceam-sw-status').textContent = animated ? 'Punch it. Lightspeed, and mind the trench.' : 'Animation is paused, so the jump stays imaginary.';
		beep(140, 1.1, 1500);
	});
	el('ceam-sw-cycle').addEventListener('click', function () {
		cycling = !cycling && cycleSeconds > 0; lastCycle = Date.now(); setControl('ceam-sw-cycle', cycling); beep(700);
	});
	el('ceam-sw-animation').addEventListener('click', function () {
		animated = !animated; setControl('ceam-sw-animation', animated); draw(performance.now()); beep(660);
	});
	if (settings.sound_allowed) {
		el('ceam-sw-sound').hidden = false;
		el('ceam-sw-sound').addEventListener('click', function () {
			sound = !sound; setControl('ceam-sw-sound', sound); renderFeed(); beep(900);
		});
	}
	el('ceam-sw-fullscreen').addEventListener('click', function () {
		if (document.fullscreenElement) { document.exitFullscreen(); }
		else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
	});
	window.addEventListener('resize', function () { if (!animated) { draw(0); } });

	el('ceam-sw-status').textContent = reduced ? 'Reduced motion respected. Animation and auto cycle are paused.' : face().lines[0];
	renderCounts(); renderCharacter(); renderMember(); renderFeed(); renderEvents(); renderTarget();
	setControl('ceam-sw-cycle', cycling); setControl('ceam-sw-animation', animated); setControl('ceam-sw-sound', false);
	el('ceam-sw-cycle').disabled = !cycleSeconds;
	clock(); window.setInterval(clock, 1000); draw(performance.now());
}());
