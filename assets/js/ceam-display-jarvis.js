(function () {
	'use strict';

	var data = {};
	try {
		data = JSON.parse(document.getElementById('ceam-jarvis-data').textContent || '{}');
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
	var wakeUntil = 0;
	var lastCycle = Date.now();
	var statusLines = [
		'All systems are looking splendid.',
		'Event targets locked. Tea remains unconfirmed.',
		'Sir Reginald is awake and wearing the good cravat.',
		'Worthing coordinates held. Costumes at maximum charm.',
		'No exact date has been invented. I am not a wizard.'
	];
	var statusIndex = 0;

	function el(id) { return document.getElementById(id); }
	function text(parent, tag, value, className) {
		var node = document.createElement(tag);
		if (className) { node.className = className; }
		node.textContent = value == null ? '' : String(value);
		parent.appendChild(node);
		return node;
	}
	function clear(node) { while (node && node.firstChild) { node.removeChild(node.firstChild); } }
	function beep(frequency) {
		if (!sound) { return; }
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();
			var oscillator = audio.createOscillator();
			var gain = audio.createGain();
			oscillator.type = 'sine';
			oscillator.frequency.value = frequency || 740;
			gain.gain.setValueAtTime(0.035, audio.currentTime);
			gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + 0.14);
			oscillator.connect(gain); gain.connect(audio.destination);
			oscillator.start(); oscillator.stop(audio.currentTime + 0.15);
		} catch (error) { sound = false; }
	}
	function pages() { return Math.max(1, Math.ceil(events.length / perPage)); }
	function select(index, announce) {
		if (!events.length) { return; }
		selected = ((index % events.length) + events.length) % events.length;
		page = Math.floor(selected / perPage);
		renderEvents(); renderTarget();
		if (announce) { beep(events[selected].state === 'unconfirmed' ? 520 : 820); }
	}
	function renderEvents() {
		var list = el('ceam-jarvis-event-list'); clear(list);
		if (!events.length) {
			text(list, 'p', 'No events are on the display at the moment.', 'ceam-jarvis-empty');
		}
		events.slice(page * perPage, page * perPage + perPage).forEach(function (event, offset) {
			var index = page * perPage + offset;
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'ceam-jarvis-event' + (event.state === 'unconfirmed' ? ' is-unconfirmed' : '');
			button.setAttribute('aria-pressed', index === selected ? 'true' : 'false');
			text(button, 'span', 'TARGET ' + String(index + 1).padStart(2, '0') + '  ' + event.state_label, 'ceam-jarvis-event-code');
			text(button, 'strong', event.title);
			text(button, 'span', event.date_label, 'ceam-jarvis-event-date');
			text(button, 'span', [event.location, event.postcode].filter(Boolean).join(', '), 'ceam-jarvis-event-place');
			button.addEventListener('click', function () { lastCycle = Date.now(); select(index, true); });
			list.appendChild(button);
		});
		el('ceam-jarvis-event-range').textContent = events.length ? events.length + ' EVENTS' : 'NO EVENTS';
		el('ceam-jarvis-event-page').textContent = 'Page ' + (page + 1) + ' of ' + pages();
		el('ceam-jarvis-events-previous').disabled = pages() < 2;
		el('ceam-jarvis-events-next').disabled = pages() < 2;
	}
	function countdown(event) {
		var box = el('ceam-jarvis-countdown'); clear(box);
		if (!event || !event.countdown_target) {
			text(box, 'p', event ? 'UNCONFIRMED. No exact date, so no countdown.' : 'Awaiting an event target.', 'ceam-jarvis-unconfirmed');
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
		var intel = el('ceam-jarvis-intel'); clear(intel);
		if (!event) {
			el('ceam-jarvis-lock').textContent = 'NO TARGET';
			el('ceam-jarvis-target-title').textContent = 'Cosplay Allstars';
			el('ceam-jarvis-target-meta').textContent = 'Create. Inspire. Unite.';
			countdown(null); return;
		}
		el('ceam-jarvis-lock').textContent = event.state === 'unconfirmed' ? 'TARGET UNCONFIRMED' : 'TARGET LOCKED';
		el('ceam-jarvis-target-title').textContent = event.title;
		el('ceam-jarvis-target-meta').textContent = [event.date_label, event.location, event.postcode].filter(Boolean).join('  |  ');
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
			var link = text(intel, 'a', 'View event', 'ceam-jarvis-link');
			link.href = event.url;
		}
		countdown(event);
	}
	function renderCounts() {
		var box = el('ceam-jarvis-counts'); clear(box);
		(data.counts || []).forEach(function (count) {
			var cell = document.createElement('div');
			text(cell, 'strong', count.value); text(cell, 'span', count.label); text(cell, 'small', count.detail);
			box.appendChild(cell);
		});
		el('ceam-jarvis-history').textContent = data.group ? data.group.history : '';
		el('ceam-jarvis-motto').textContent = data.group ? data.group.motto.toUpperCase() : '';
		var growth = el('ceam-jarvis-growth'); clear(growth);
		var rows = data.group && Array.isArray(data.group.growth) ? data.group.growth : [];
		var maximum = Math.max.apply(null, rows.map(function (row) { return Number(row.value) || 0; }).concat([1]));
		rows.forEach(function (row) {
			var line = document.createElement('div'); line.className = 'ceam-jarvis-bar';
			text(line, 'span', row.year);
			var track = document.createElement('span'); track.className = 'ceam-jarvis-track';
			var fill = document.createElement('span'); fill.style.width = Math.max(3, Number(row.value) / maximum * 100) + '%';
			track.appendChild(fill); line.appendChild(track); text(line, 'strong', row.label);
			growth.appendChild(line);
		});
	}
	function renderCharacter() {
		var box = el('ceam-jarvis-character'); clear(box);
		var character = data.character || {};
		if (character.image_url) {
			var image = document.createElement('img');
			image.src = character.image_url;
			image.alt = 'Holographic blueprint of ' + (character.name || 'Sir Reginald');
			box.appendChild(image);
		}
		var copy = document.createElement('div');
		text(copy, 'h3', character.name || '');
		text(copy, 'p', character.also_known || '', 'ceam-jarvis-aka');
		text(copy, 'p', character.description || '');
		var list = document.createElement('ul');
		(character.facts || []).forEach(function (fact) { text(list, 'li', fact); });
		copy.appendChild(list); box.appendChild(copy);
	}
	function renderMember() {
		if (!members.length) { return; }
		el('ceam-jarvis-members-panel').hidden = false;
		var member = members[memberIndex % members.length];
		var box = el('ceam-jarvis-member'); clear(box);
		if (member.photo_url) {
			var image = document.createElement('img');
			image.src = member.photo_url; image.alt = member.name; image.loading = 'lazy';
			box.appendChild(image);
		} else {
			text(box, 'div', 'CA', 'ceam-jarvis-member-placeholder');
		}
		var copy = document.createElement('div');
		var heading = text(copy, 'h3', '');
		var link = text(heading, 'a', member.name); link.href = member.url;
		if (member.favourite) { text(copy, 'p', 'Favourite cosplay: ' + member.favourite, 'ceam-jarvis-favourite'); }
		text(copy, 'p', member.bio || 'A Cosplay Allstars member.', 'ceam-jarvis-bio');
		box.appendChild(copy);
	}
	function renderFeed() {
		var feed = el('ceam-jarvis-feed'); clear(feed);
		var confirmed = events.filter(function (event) { return event.state === 'confirmed'; }).length;
		var unconfirmed = events.length - confirmed;
		[
			'CORE ............ ONLINE',
			'CONFIRMED ....... ' + confirmed,
			'UNCONFIRMED ..... ' + unconfirmed,
			'MEMBER PANEL .... ' + (members.length ? 'AUTHORISED' : 'NOT IN THIS RESPONSE'),
			'SOUND ........... ' + (sound ? 'ON' : 'OFF'),
			'DATA SOURCE ..... COSPLAY ALLSTARS'
		].forEach(function (line) { text(feed, 'li', line); });
		el('ceam-jarvis-generated').textContent = data.generated_at ? 'Data ' + new Date(data.generated_at).toLocaleString() : '';
	}
	function setControl(id, value) {
		var button = el(id);
		button.setAttribute('aria-pressed', value ? 'true' : 'false');
		var span = button.querySelector('span');
		if (span) { span.textContent = value ? 'ON' : 'OFF'; }
	}
	function clock() {
		var now = new Date();
		el('ceam-jarvis-clock').textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
		el('ceam-jarvis-date').textContent = now.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).toUpperCase();
		var hour = now.getHours();
		el('ceam-jarvis-greeting').textContent = hour < 12 ? 'GOOD MORNING' : (hour < 18 ? 'GOOD AFTERNOON' : 'GOOD EVENING');
		if (events[selected] && events[selected].countdown_target) { countdown(events[selected]); }
		if (cycling && cycleSeconds && Date.now() - lastCycle >= cycleSeconds * 1000) {
			lastCycle = Date.now();
			if (events.length > 1) { select(selected + 1, false); }
			if (members.length > 1) { memberIndex = (memberIndex + 1) % members.length; renderMember(); }
			statusIndex = (statusIndex + 1) % statusLines.length;
			el('ceam-jarvis-status').textContent = statusLines[statusIndex];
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
	function draw(time) {
		var canvas = el('ceam-jarvis-core');
		var wave = el('ceam-jarvis-wave');
		if (!canvas || !wave) { return; }
		var ratio = fit(canvas); fit(wave);
		var ctx = canvas.getContext('2d');
		var w = canvas.width; var h = canvas.height; var x = w / 2; var y = h / 2;
		var base = Math.min(w, h) * 0.43;
		var t = animated ? time / 1000 : 0;
		var wake = Date.now() < wakeUntil ? 1.45 : 1;
		ctx.clearRect(0, 0, w, h);
		ctx.save(); ctx.translate(x, y);
		var glow = ctx.createRadialGradient(0, 0, 0, 0, 0, base);
		glow.addColorStop(0, 'rgba(140,236,255,.34)'); glow.addColorStop(0.45, 'rgba(30,123,255,.13)'); glow.addColorStop(1, 'rgba(0,0,0,0)');
		ctx.fillStyle = glow; ctx.beginPath(); ctx.arc(0, 0, base, 0, Math.PI * 2); ctx.fill();
		[0.98, 0.84, 0.69, 0.53, 0.38].forEach(function (scale, index) {
			ctx.save(); ctx.rotate(t * (index % 2 ? -0.16 : 0.12) * wake + index);
			ctx.strokeStyle = index === 2 ? 'rgba(255,79,163,.82)' : 'rgba(56,220,255,' + (0.38 + index * 0.1) + ')';
			ctx.lineWidth = (index === 1 ? 5 : 2) * ratio;
			ctx.setLineDash(index % 2 ? [18 * ratio, 10 * ratio] : [70 * ratio, 18 * ratio, 8 * ratio, 18 * ratio]);
			ctx.beginPath(); ctx.arc(0, 0, base * scale, 0, Math.PI * 2); ctx.stroke();
			for (var i = 0; i < 36; i++) {
				var a = i / 36 * Math.PI * 2; var r = base * scale;
				ctx.beginPath();
				ctx.moveTo(Math.cos(a) * r, Math.sin(a) * r);
				ctx.lineTo(Math.cos(a) * (r + (i % 3 ? 5 : 11) * ratio), Math.sin(a) * (r + (i % 3 ? 5 : 11) * ratio));
				ctx.stroke();
			}
			ctx.restore();
		});
		var sweep = t * 0.75 * wake;
		var gradient = ctx.createConicGradient ? ctx.createConicGradient(sweep, 0, 0) : null;
		if (gradient) {
			gradient.addColorStop(0, 'rgba(56,220,255,.28)'); gradient.addColorStop(0.12, 'rgba(56,220,255,0)'); gradient.addColorStop(1, 'rgba(56,220,255,0)');
			ctx.fillStyle = gradient; ctx.beginPath(); ctx.arc(0, 0, base * 0.96, 0, Math.PI * 2); ctx.fill();
		}
		ctx.strokeStyle = 'rgba(140,236,255,.9)'; ctx.lineWidth = 2 * ratio;
		ctx.beginPath(); ctx.moveTo(0, 0); ctx.lineTo(Math.cos(sweep) * base * 0.96, Math.sin(sweep) * base * 0.96); ctx.stroke();
		ctx.restore();

		var wctx = wave.getContext('2d');
		wctx.clearRect(0, 0, wave.width, wave.height);
		wctx.strokeStyle = 'rgba(56,220,255,.9)'; wctx.lineWidth = 2 * ratio; wctx.beginPath();
		for (var px = 0; px < wave.width; px += 4 * ratio) {
			var phase = px / wave.width;
			var envelope = Math.sin(phase * Math.PI);
			var value = Math.sin(phase * 44 + t * 5) * 0.55 + Math.sin(phase * 91 - t * 3) * 0.3;
			var py = wave.height / 2 + value * envelope * wave.height * 0.36 * wake;
			if (px === 0) { wctx.moveTo(px, py); } else { wctx.lineTo(px, py); }
		}
		wctx.stroke();
		if (animated) { window.requestAnimationFrame(draw); }
	}

	el('ceam-jarvis-events-previous').addEventListener('click', function () {
		page = (page - 1 + pages()) % pages(); selected = page * perPage; lastCycle = Date.now(); renderEvents(); renderTarget(); beep(620);
	});
	el('ceam-jarvis-events-next').addEventListener('click', function () {
		page = (page + 1) % pages(); selected = page * perPage; lastCycle = Date.now(); renderEvents(); renderTarget(); beep(720);
	});
	el('ceam-jarvis-member-next').addEventListener('click', function () {
		if (members.length) { memberIndex = (memberIndex + 1) % members.length; renderMember(); beep(880); }
	});
	el('ceam-jarvis-wake').addEventListener('click', function () {
		wakeUntil = Date.now() + 2400;
		statusIndex = (statusIndex + 1) % statusLines.length;
		el('ceam-jarvis-status').textContent = statusLines[statusIndex];
		if (!animated) { draw(0); }
		beep(980);
	});
	el('ceam-jarvis-cycle').addEventListener('click', function () {
		cycling = !cycling && cycleSeconds > 0; lastCycle = Date.now(); setControl('ceam-jarvis-cycle', cycling); beep(700);
	});
	el('ceam-jarvis-animation').addEventListener('click', function () {
		animated = !animated; setControl('ceam-jarvis-animation', animated); draw(performance.now()); beep(660);
	});
	if (settings.sound_allowed) {
		el('ceam-jarvis-sound').hidden = false;
		el('ceam-jarvis-sound').addEventListener('click', function () {
			sound = !sound; setControl('ceam-jarvis-sound', sound); renderFeed(); beep(900);
		});
	}
	el('ceam-jarvis-fullscreen').addEventListener('click', function () {
		if (document.fullscreenElement) { document.exitFullscreen(); }
		else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
	});
	window.addEventListener('resize', function () { if (!animated) { draw(0); } });

	el('ceam-jarvis-status').textContent = reduced ? 'Reduced motion respected. Animation and auto cycle are paused.' : statusLines[0];
	renderCounts(); renderCharacter(); renderMember(); renderFeed(); renderEvents(); renderTarget();
	setControl('ceam-jarvis-cycle', cycling); setControl('ceam-jarvis-animation', animated); setControl('ceam-jarvis-sound', false);
	el('ceam-jarvis-cycle').disabled = !cycleSeconds;
	clock(); window.setInterval(clock, 1000); draw(performance.now());
}());
