/*
 * CEAM 0.67.0 Doctor Who inspired display.
 *
 * A skin only: every event, count and group fact arrives in
 * the shared CEAM display contract printed into the document,
 * exactly as Jarvis and the other inspired consoles receive
 * it, and the members panel is present only where the server
 * gate allowed it. This script fetches nothing and builds every
 * node with textContent. Planned events stay UNCONFIRMED with
 * a planned month only and no countdown.
 *
 * The console room, central column, roundels, scanner screens,
 * generic pocket scanner, plain blue panelled door and vortex
 * are original canvas and CSS code drawn for CEAM. No official
 * logo, still, broadcaster artwork, traced ship, police box
 * signage, character artwork or catchphrase is used.
 */
(function () {
	'use strict';

	var data = {};
	try {
		data = JSON.parse(document.getElementById('ceam-who-data').textContent || '{}');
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
	var mode = 'console';
	var statusIndex = 0;
	var runStarted = 0;
	var runDuration = 3600;
	var tapStart = null;
	var lastTap = null;
	var grabAt = 0;
	var modes = {
		console: {
			subtitle: 'Console room, Worthing coordinates',
			online: 'ROTOR TURNING',
			eventsTitle: 'Scanner coordinates',
			countsTitle: 'Console record',
			feedTitle: 'Pocket scanner feed',
			clockLabel: 'CONSOLE ROOM CLOCK',
			host: 'SIR REGINALD, CONSOLE KEEPER',
			code: 'COORDINATE',
			locked: 'COORDINATES SET',
			unconfirmed: 'COORDINATES UNCONFIRMED',
			lines: [
				'The roundels are warm and the kettle is on. Sir Reginald has checked the coordinates twice.',
				'No exact date has been invented. The question mark is doing honest work.',
				'Top hat straight. Monocle polished. Central column merely showing off.',
				'The scanner is decorative. The events and counts are real Cosplay Allstars data.',
				'All journeys are display only. The carnival remains in Worthing.'
			],
			paint: { glow: '#55e6d5', warm: '#ffb36b', copper: '#c47a3a' }
		},
		vortex: {
			subtitle: 'Vortex flight, same Worthing facts',
			online: 'IN THE VORTEX',
			eventsTitle: 'Scanner coordinates',
			countsTitle: 'Console record',
			feedTitle: 'Vortex scanner feed',
			clockLabel: 'SHIP CLOCK, IN FLIGHT',
			host: 'SIR REGINALD, FLIGHT DUTY',
			code: 'COORDINATE',
			locked: 'COORDINATES SET',
			unconfirmed: 'COORDINATES UNCONFIRMED',
			lines: [
				'The vortex is for atmosphere. The facts have not moved an inch.',
				'Sir Reginald advises holding the top hat and reading the date label.',
				'No exact date has been invented, however brightly the stars swirl.',
				'The rotor is rising. The countdown is keeping honest time.',
				'Blue light, warm copper, all carnivals accounted for.'
			],
			paint: { glow: '#7db8ff', warm: '#ff9d5c', copper: '#9a5a34' }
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
	function renderEvents() {
		var list = el('ceam-who-event-list'); clear(list);
		if (!events.length) {
			text(list, 'p', 'No coordinates are set at the moment.', 'ceam-who-empty');
		}
		pageEvents().forEach(function (event, offset) {
			var index = page * perPage + offset;
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'ceam-who-event' + (event.state === 'unconfirmed' ? ' is-unconfirmed' : '');
			button.setAttribute('aria-pressed', index === selected ? 'true' : 'false');
			text(button, 'span', String(index + 1).padStart(2, '0'), 'ceam-who-event-plate');
			var copy = document.createElement('span'); copy.className = 'ceam-who-event-copy';
			text(copy, 'span', face().code + ' ' + String(index + 1).padStart(2, '0') + '  ' + event.state_label, 'ceam-who-event-code');
			text(copy, 'strong', event.title);
			text(copy, 'span', event.date_label, 'ceam-who-event-date');
			text(copy, 'span', [event.location, event.postcode].filter(Boolean).join(', '), 'ceam-who-event-place');
			button.appendChild(copy);
			button.addEventListener('click', function () { lastCycle = Date.now(); select(index, true); });
			list.appendChild(button);
		});
		el('ceam-who-event-range').textContent = events.length ? events.length + ' EVENTS' : 'NO EVENTS';
		el('ceam-who-event-page').textContent = 'Page ' + (page + 1) + ' of ' + pages();
		el('ceam-who-events-previous').disabled = pages() < 2;
		el('ceam-who-events-next').disabled = pages() < 2;
	}
	function countdown(event) {
		var box = el('ceam-who-countdown'); clear(box);
		if (!event || !event.countdown_target) {
			text(box, 'p', event ? 'UNCONFIRMED. No exact date, so no countdown.' : 'Awaiting coordinates.', 'ceam-who-unconfirmed');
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
		var intel = el('ceam-who-intel'); clear(intel);
		if (!event) {
			el('ceam-who-lock').textContent = 'NO COORDINATES CHOSEN';
			el('ceam-who-target-title').textContent = 'Cosplay Allstars';
			el('ceam-who-target-meta').textContent = 'Create. Inspire. Unite.';
			countdown(null); return;
		}
		el('ceam-who-lock').textContent = event.state === 'unconfirmed' ? face().unconfirmed : face().locked;
		el('ceam-who-target-title').textContent = event.title;
		el('ceam-who-target-meta').textContent = [event.date_label, event.location, event.postcode].filter(Boolean).join('  |  ');
		if (event.cover_url) {
			var image = document.createElement('img');
			image.src = event.cover_url; image.alt = ''; image.loading = 'lazy';
			intel.appendChild(image);
		}
		text(intel, 'p', 'SCANNER FILE, COORDINATE ' + String(selected + 1).padStart(2, '0'), 'ceam-who-file-head');
		var list = document.createElement('dl');
		[['Status', event.state_label], ['Date', event.date_label], ['Venue', event.location], ['Postcode', event.postcode], ['Type', event.event_type]].forEach(function (pair) {
			if (!pair[1]) { return; }
			text(list, 'dt', pair[0]); text(list, 'dd', pair[1]);
		});
		intel.appendChild(list);
		if (event.url) {
			var link = text(intel, 'a', 'View event', 'ceam-who-link');
			link.href = event.url;
		}
		countdown(event);
	}
	function renderCounts() {
		var box = el('ceam-who-counts'); clear(box);
		(data.counts || []).forEach(function (count) {
			var cell = document.createElement('div'); cell.className = 'ceam-who-count';
			var copy = document.createElement('div');
			text(copy, 'span', count.label); text(copy, 'small', count.detail);
			cell.appendChild(copy);
			text(cell, 'strong', count.value);
			box.appendChild(cell);
		});
		el('ceam-who-history').textContent = data.group ? data.group.history : '';
		el('ceam-who-motto').textContent = data.group ? data.group.motto.toUpperCase() : '';
		var growth = el('ceam-who-growth'); clear(growth);
		var rows = data.group && Array.isArray(data.group.growth) ? data.group.growth : [];
		var maximum = Math.max.apply(null, rows.map(function (row) { return Number(row.value) || 0; }).concat([1]));
		rows.forEach(function (row) {
			var column = document.createElement('div'); column.className = 'ceam-who-marker-col';
			text(column, 'strong', row.label);
			var road = document.createElement('span'); road.className = 'ceam-who-tube';
			var fill = document.createElement('span'); fill.className = 'ceam-who-tube-fill';
			fill.style.height = Math.max(7, Number(row.value) / maximum * 100) + '%';
			road.appendChild(fill);
			column.appendChild(road);
			text(column, 'span', row.year, 'ceam-who-marker-year');
			growth.appendChild(column);
		});
	}
	function renderCharacter() {
		var box = el('ceam-who-character'); clear(box);
		var character = data.character || {};
		if (character.image_url) {
			var image = document.createElement('img');
			image.src = character.image_url;
			image.alt = 'Sir Reginald beside an original console room column, ' + (character.name || 'Sir Reginald Clawsworth III');
			box.appendChild(image);
		}
		var copy = document.createElement('div');
		text(copy, 'h3', character.name || '');
		text(copy, 'p', character.also_known || '', 'ceam-who-aka');
		text(copy, 'p', character.description || '');
		var list = document.createElement('ul');
		(character.facts || []).forEach(function (fact) { text(list, 'li', fact); });
		copy.appendChild(list); box.appendChild(copy);
	}
	function renderMember() {
		if (!members.length) { return; }
		el('ceam-who-members-panel').hidden = false;
		var member = members[memberIndex % members.length];
		var box = el('ceam-who-member'); clear(box);
		if (member.photo_url) {
			var image = document.createElement('img');
			image.src = member.photo_url; image.alt = member.name; image.loading = 'lazy';
			box.appendChild(image);
		} else {
			text(box, 'div', 'CA', 'ceam-who-member-placeholder');
		}
		var copy = document.createElement('div');
		var heading = text(copy, 'h3', '');
		var link = text(heading, 'a', member.name); link.href = member.url;
		if (member.favourite) { text(copy, 'p', 'Favourite cosplay: ' + member.favourite, 'ceam-who-favourite'); }
		text(copy, 'p', member.bio || 'A Cosplay Allstars member.', 'ceam-who-bio');
		box.appendChild(copy);
	}
	function renderFeed() {
		var feed = el('ceam-who-feed'); clear(feed);
		var confirmed = events.filter(function (event) { return event.state === 'confirmed'; }).length;
		var unconfirmed = events.length - confirmed;
		[
			'BASE ....... WORTHING',
			'MODE ....... ' + (mode === 'console' ? 'CONSOLE ROOM' : 'VORTEX FLIGHT'),
			'SCANNER .... DECORATIVE',
			'CONFIRMED .. ' + confirmed,
			'UNCONFIRMED  ' + unconfirmed,
			'MEMBERS .... ' + (members.length ? 'AUTHORISED' : 'NOT IN THIS RESPONSE'),
			'SOUND ...... ' + (sound ? 'ON' : 'OFF'),
			'DATA ....... COSPLAY ALLSTARS'
		].forEach(function (line) { text(feed, 'li', line); });
		el('ceam-who-generated').textContent = data.generated_at ? 'Data ' + new Date(data.generated_at).toLocaleString() : '';
	}
	function setControl(id, value) {
		var button = el(id);
		button.setAttribute('aria-pressed', value ? 'true' : 'false');
		var span = button.querySelector('span');
		if (span) { span.textContent = value ? 'ON' : 'OFF'; }
	}
	function setMode(next, announce) {
		mode = modes[next] ? next : 'console';
		el('ceam-who').setAttribute('data-mode', mode);
		el('ceam-who-mode-console').setAttribute('aria-pressed', mode === 'console' ? 'true' : 'false');
		el('ceam-who-mode-vortex').setAttribute('aria-pressed', mode === 'vortex' ? 'true' : 'false');
		el('ceam-who-subtitle').textContent = face().subtitle;
		el('ceam-who-online-label').textContent = face().online;
		el('ceam-who-events-title').textContent = face().eventsTitle;
		el('ceam-who-counts-title').textContent = face().countsTitle;
		el('ceam-who-feed-title').textContent = face().feedTitle;
		el('ceam-who-clock-label').textContent = face().clockLabel;
		el('ceam-who-host-name').textContent = face().host;
		statusIndex = statusIndex % face().lines.length;
		if (!reduced || announce) { el('ceam-who-status').textContent = face().lines[statusIndex]; }
		renderEvents(); renderTarget(); renderFeed();
		if (!animated) { draw(0); }
		if (announce) { beep(mode === 'console' ? 523 : 784, 0.2, mode === 'console' ? 659 : 1046); }
	}
	function clock() {
		var now = new Date();
		el('ceam-who-clock').textContent = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
		el('ceam-who-date').textContent = now.toLocaleDateString([], { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).toUpperCase();
		if (events[selected] && events[selected].countdown_target) { countdown(events[selected]); }
		if (cycling && cycleSeconds && Date.now() - lastCycle >= cycleSeconds * 1000) {
			lastCycle = Date.now();
			if (events.length > 1) { select(selected + 1, false); }
			if (members.length > 1) { memberIndex = (memberIndex + 1) % members.length; renderMember(); }
			statusIndex = (statusIndex + 1) % face().lines.length;
			el('ceam-who-status').textContent = face().lines[statusIndex];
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
	/* The vortex flight timeline: rotor rises and quickens, the
	 * swirl and scanner light hold, then everything settles.
	 * Display only; an unconfirmed coordinate stays unconfirmed. */
	function runState() {
		if (!animated || !runStarted) { return { lift: 0, flare: 0, running: 0 }; }
		var ms = Date.now() - runStarted;
		if (ms >= runDuration) { runStarted = 0; return { lift: 0, flare: 0, running: 0 }; }
		if (ms < 1300) { return { lift: ease(ms / 1300), flare: ease(ms / 1300), running: 1 }; }
		if (ms < 2700) { return { lift: 1, flare: 1, running: 1 }; }
		return { lift: 1 - ease((ms - 2700) / 900), flare: 1 - ease((ms - 2700) / 900), running: 1 };
	}
	function orb(ctx, x, y, r, colour, alpha) {
		var g = ctx.createRadialGradient(x - r * .3, y - r * .35, 1, x, y, r * 2.2);
		g.addColorStop(0, 'rgba(255,250,230,' + alpha + ')');
		g.addColorStop(.32, colour); g.addColorStop(1, 'rgba(0,0,0,0)');
		ctx.fillStyle = g; ctx.beginPath(); ctx.arc(x, y, r * 2.2, 0, Math.PI * 2); ctx.fill();
	}
	function roundel(ctx, x, y, r, lit, ratio, t, seed) {
		var pulse = animated ? .82 + .18 * Math.sin(t * .0012 + seed) : .9;
		ctx.fillStyle = '#241611'; ctx.beginPath(); ctx.arc(x, y, r, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = '#a96f3d'; ctx.lineWidth = Math.max(2, r * .09); ctx.stroke();
		ctx.strokeStyle = 'rgba(255,205,145,.55)'; ctx.lineWidth = Math.max(1, ratio);
		ctx.beginPath(); ctx.arc(x, y, r * .82, 0, Math.PI * 2); ctx.stroke();
		var g = ctx.createRadialGradient(x - r*.25, y - r*.3, 1, x, y, r*.78);
		g.addColorStop(0, lit ? 'rgba(255,240,205,' + pulse + ')' : '#52616a');
		g.addColorStop(.55, lit ? (mode === 'vortex' ? '#315f9e' : '#d98a3d') : '#26343d');
		g.addColorStop(1, '#101820');
		ctx.fillStyle = g; ctx.beginPath(); ctx.arc(x, y, r * .76, 0, Math.PI * 2); ctx.fill();
		ctx.strokeStyle = 'rgba(255,255,255,.28)'; ctx.lineWidth = Math.max(1, ratio);
		ctx.beginPath(); ctx.arc(x, y, r * .48, Math.PI * 1.05, Math.PI * 1.62); ctx.stroke();
		[-.72,-.36,0,.36,.72].forEach(function (a) {
			ctx.fillStyle = '#e2a866'; ctx.beginPath();
			ctx.arc(x + Math.sin(a * 3.2) * r * .9, y - Math.cos(a * 3.2) * r * .9, Math.max(1.2, r*.045), 0, Math.PI*2); ctx.fill();
		});
	}
	function scannerScreen(ctx, x, y, w, h, ratio, t, flip, flare) {
		ctx.save(); ctx.translate(x + w/2, y + h/2); ctx.rotate(flip * .035); ctx.translate(-w/2, -h/2);
		ctx.fillStyle = '#1c120d'; roundRect(ctx, 0, 0, w, h, 14*ratio); ctx.fill();
		ctx.strokeStyle = '#c47a3a'; ctx.lineWidth = 4*ratio; ctx.stroke();
		ctx.strokeStyle = 'rgba(255,205,145,.6)'; ctx.lineWidth = ratio; roundRect(ctx, 5*ratio,5*ratio,w-10*ratio,h-10*ratio,10*ratio); ctx.stroke();
		var ix=10*ratio, iy=10*ratio, iw=w-20*ratio, ih=h-20*ratio;
		var g=ctx.createLinearGradient(0,iy,0,iy+ih); g.addColorStop(0,'#0a2f42'); g.addColorStop(1,'#06131f');
		ctx.fillStyle=g; roundRect(ctx,ix,iy,iw,ih,8*ratio); ctx.fill();
		ctx.save(); roundRect(ctx,ix,iy,iw,ih,8*ratio); ctx.clip();
		for (var i=0;i<34;i++) { var sx=ix+((i*47+13)%97)/97*iw, sy=iy+((i*31+7)%89)/89*ih;
			ctx.fillStyle=i%5?'rgba(190,240,255,.8)':'rgba(255,205,145,.95)'; ctx.beginPath(); ctx.arc(sx,sy,(i%3+1)*ratio*.8,0,Math.PI*2); ctx.fill(); }
		var cx=ix+iw*.5, cy=iy+ih*.52;
		[.18,.32,.46].forEach(function (r,j) {
			ctx.strokeStyle=j===1?'rgba(255,179,107,.85)':'rgba(85,230,213,.75)'; ctx.lineWidth=1.6*ratio;
			ctx.beginPath(); ctx.ellipse(cx,cy,iw*r,ih*r*.62,flip*.28,0,Math.PI*2); ctx.stroke();
			var a=(animated?t*.00035*(j+1):j*2)+j*2.1;
			orb(ctx,cx+Math.cos(a)*iw*r,cy+Math.sin(a)*ih*r*.62,(4+flare*3)*ratio,j===1?'rgba(255,179,107,.9)':'rgba(85,230,213,.9)',.95);
		});
		ctx.strokeStyle='rgba(125,184,255,.35)'; ctx.lineWidth=ratio;
		for (var k=1;k<5;k++){ctx.beginPath();ctx.moveTo(ix+iw*k/5,iy);ctx.lineTo(ix+iw*k/5,iy+ih);ctx.stroke();}
		if (animated) { var sweep=ix+((t*.045)%(iw+40*ratio))-20*ratio;
			var sg=ctx.createLinearGradient(sweep-24*ratio,0,sweep,0); sg.addColorStop(0,'rgba(85,230,213,0)'); sg.addColorStop(1,'rgba(85,230,213,.28)');
			ctx.fillStyle=sg; ctx.fillRect(sweep-24*ratio,iy,24*ratio,ih); }
		ctx.fillStyle='rgba(255,255,255,.10)'; ctx.beginPath(); ctx.moveTo(ix,iy+ih); ctx.lineTo(ix+iw*.42,iy); ctx.lineTo(ix+iw*.62,iy); ctx.lineTo(ix+iw*.2,iy+ih); ctx.closePath(); ctx.fill();
		ctx.restore();
		/* Brass arm and lamps, all inside the screen bounds. */
		ctx.strokeStyle='#8a542c'; ctx.lineWidth=6*ratio; ctx.lineCap='round';
		ctx.beginPath(); ctx.moveTo(w/2,h); ctx.lineTo(w/2+flip*w*.12,h+18*ratio); ctx.stroke();
		ctx.restore();
	}
	function blueDoor(ctx, x, y, w, h, ratio) {
		/* Plain original blue panelled door: no sign, words or lamp text. */
		ctx.fillStyle='#0c1d38'; ctx.fillRect(x-5*ratio,y-7*ratio,w+10*ratio,h+7*ratio);
		var g=ctx.createLinearGradient(x,0,x+w,0); g.addColorStop(0,'#173d6e'); g.addColorStop(.5,'#1f4d84'); g.addColorStop(1,'#122f58');
		ctx.fillStyle=g; ctx.fillRect(x,y,w,h);
		ctx.strokeStyle='#08162b'; ctx.lineWidth=3*ratio; ctx.strokeRect(x,y,w,h);
		ctx.beginPath(); ctx.moveTo(x+w/2,y); ctx.lineTo(x+w/2,y+h); ctx.stroke();
		for (var r=0;r<4;r++) for (var c=0;c<2;c++) {
			var px=x+8*ratio+c*w/2, py=y+10*ratio+r*h/4, pw=w/2-16*ratio, ph=h/4-18*ratio;
			ctx.fillStyle=r===0?'rgba(180,225,255,.72)':'rgba(8,22,43,.34)'; ctx.fillRect(px,py,pw,ph);
			ctx.strokeStyle='rgba(5,14,28,.9)'; ctx.lineWidth=2*ratio; ctx.strokeRect(px,py,pw,ph);
			ctx.strokeStyle='rgba(150,195,235,.35)'; ctx.lineWidth=ratio; ctx.strokeRect(px+3*ratio,py+3*ratio,pw-6*ratio,ph-6*ratio);
			if(r===0){ctx.beginPath();ctx.moveTo(px+pw/2,py);ctx.lineTo(px+pw/2,py+ph);ctx.moveTo(px,py+ph/2);ctx.lineTo(px+pw,py+ph/2);ctx.stroke();}
		}
		ctx.fillStyle='#d9a65f'; ctx.beginPath(); ctx.arc(x+w/2-7*ratio,y+h*.55,4*ratio,0,Math.PI*2); ctx.fill();
	}
	function pocketScanner(ctx, x, y, len, ratio, t, flare) {
		ctx.save(); ctx.translate(x,y); ctx.rotate(-.62);
		ctx.strokeStyle='#2b1a10'; ctx.lineWidth=9*ratio; ctx.lineCap='round';
		ctx.beginPath(); ctx.moveTo(0,len*.42); ctx.lineTo(0,-len*.18); ctx.stroke();
		ctx.strokeStyle='#b8c4c9'; ctx.lineWidth=5*ratio; ctx.beginPath(); ctx.moveTo(0,len*.38); ctx.lineTo(0,-len*.2); ctx.stroke();
		ctx.strokeStyle='#c47a3a'; ctx.lineWidth=7*ratio; ctx.beginPath(); ctx.moveTo(0,len*.16); ctx.lineTo(0,len*.02); ctx.stroke();
		[-1,0,1].forEach(function(i){ctx.strokeStyle='#d9a65f';ctx.lineWidth=2.4*ratio;ctx.beginPath();ctx.moveTo(0,-len*.18);ctx.quadraticCurveTo(i*14*ratio,-len*.34,i*18*ratio,-len*.48);ctx.stroke();});
		orb(ctx,0,-len*.42,(7+flare*6+(animated?Math.sin(t*.006)*1.5:0))*ratio,'rgba(70,170,255,.95)',1);
		ctx.restore();
	}
	function coordinateOrb(ctx, cx, y, r, label, chosen, unconfirmed, ratio, t) {
		if (chosen) { ctx.save(); ctx.strokeStyle=face().paint.warm; ctx.lineWidth=3*ratio;
			ctx.setLineDash([8*ratio,6*ratio]); ctx.lineDashOffset=animated?-t*.025:0;
			ctx.beginPath(); ctx.arc(cx,y,r*1.38,0,Math.PI*2); ctx.stroke(); ctx.restore(); }
		ctx.fillStyle='#1d130e'; ctx.beginPath(); ctx.arc(cx,y,r,0,Math.PI*2); ctx.fill();
		ctx.strokeStyle='#d9a65f'; ctx.lineWidth=3.5*ratio; ctx.stroke();
		var g=ctx.createRadialGradient(cx-r*.3,y-r*.35,1,cx,y,r);
		g.addColorStop(0,'#dffcff'); g.addColorStop(.45,unconfirmed?'#d98a3d':'#168a91'); g.addColorStop(1,'#0a2436');
		ctx.fillStyle=g; ctx.beginPath(); ctx.arc(cx,y,r*.82,0,Math.PI*2); ctx.fill();
		ctx.strokeStyle='rgba(255,255,255,.5)'; ctx.lineWidth=ratio;
		ctx.beginPath(); ctx.ellipse(cx,y,r*.62,r*.28,-.35,0,Math.PI*2); ctx.stroke();
		ctx.fillStyle='#ffffff'; ctx.textAlign='center'; ctx.textBaseline='middle';
		ctx.font='700 '+Math.round(r*.72)+'px "Share Tech Mono", monospace'; ctx.fillText(label,cx,y+ratio);
		if (unconfirmed) { var bx=cx+r*.82, by=y-r*.82;
			ctx.fillStyle='#ffb36b'; ctx.beginPath(); ctx.arc(bx,by,r*.42,0,Math.PI*2); ctx.fill();
			ctx.strokeStyle='#3a2112'; ctx.lineWidth=2*ratio; ctx.stroke();
			ctx.fillStyle='#2b170c'; ctx.font='700 '+Math.round(r*.58)+'px Barlow, sans-serif'; ctx.fillText('?',bx,by+ratio); }
	}
	function vortexSwirl(ctx, w, h, ratio, t, strength) {
		if (strength <= .02) { return; }
		ctx.save(); ctx.globalAlpha=Math.min(1,strength);
		var cx=w/2, cy=h*.46;
		for (var arm=0;arm<7;arm++) {
			ctx.strokeStyle=arm%2?'rgba(255,145,80,.62)':'rgba(80,165,255,.72)';
			ctx.lineWidth=(3+arm%3*2)*ratio; ctx.lineCap='round'; ctx.beginPath();
			for (var i=0;i<=42;i++) { var p=i/42, a=arm*0.9+p*5.2+(animated?t*.00045:0);
				var rr=(.05+p*.62)*Math.max(w,h), x=cx+Math.cos(a)*rr, y=cy+Math.sin(a)*rr*.58;
				if(i){ctx.lineTo(x,y);}else{ctx.moveTo(x,y);} }
			ctx.stroke();
		}
		for (var s=0;s<70;s++) { var q=((s*37)%100)/100, aa=s*2.4+(animated?t*.0007:0)+q*4;
			var rad=(.08+q*.58)*Math.max(w,h);
			ctx.fillStyle=s%4?'rgba(220,245,255,.95)':'rgba(255,205,145,.95)';
			ctx.beginPath(); ctx.arc(cx+Math.cos(aa)*rad,cy+Math.sin(aa)*rad*.58,(1+(s%3))*ratio,0,Math.PI*2); ctx.fill(); }
		ctx.restore();
	}
	function draw(time) {
		var canvas=el('ceam-who-console'); if(!canvas||!canvas.getContext){return;}
		var ratio=fit(canvas), ctx=canvas.getContext('2d'), w=canvas.width, h=canvas.height;
		var t=animated?(time||performance.now()):0, state=runState();
		var cssW=w/ratio, narrow=cssW<520;
		var g=ctx.createLinearGradient(0,0,0,h);
		g.addColorStop(0,mode==='vortex'?'#101b3d':'#2b1d16'); g.addColorStop(.58,mode==='vortex'?'#17264a':'#3a261a'); g.addColorStop(1,'#120d12');
		ctx.fillStyle=g; ctx.fillRect(0,0,w,h);
		/* Curved copper wall, ribs and a high lit arch. */
		ctx.fillStyle=mode==='vortex'?'rgba(35,55,96,.72)':'rgba(91,57,35,.72)';
		ctx.beginPath(); ctx.ellipse(w/2,h*.48,w*.56,h*.58,0,Math.PI,Math.PI*2); ctx.lineTo(w,h*.82); ctx.lineTo(0,h*.82); ctx.closePath(); ctx.fill();
		for(var rib=-5;rib<=5;rib++){ctx.strokeStyle='rgba(217,166,95,.34)';ctx.lineWidth=3*ratio;
			ctx.beginPath();ctx.moveTo(w/2+rib*w*.035,h*.04);ctx.quadraticCurveTo(w/2+rib*w*.105,h*.38,w/2+rib*w*.13,h*.82);ctx.stroke();}
		[.50,.43,.36].forEach(function(r,j){ctx.strokeStyle=j?'rgba(217,166,95,.45)':'rgba(85,230,213,.55)';ctx.lineWidth=(j?2:4)*ratio;
			ctx.beginPath();ctx.ellipse(w/2,h*.52,w*r,h*(r+.06),0,Math.PI*1.04,Math.PI*1.96);ctx.stroke();});
		/* Roundels in perspective rows, kept clear of the column. */
		[0.16,0.34,0.52,0.69].forEach(function(y,row){
			[-.43,-.34,-.25,.25,.34,.43].forEach(function(x,j){
				if(row===3&&Math.abs(x)<.3){return;}
				roundel(ctx,w*(.5+x),h*y,Math.min(w,h)*(narrow?.052:.058)*(1-Math.abs(x)*.18),(row+j)%4!==0,ratio,t,row*3+j);
			});
		});
		if(mode==='vortex'){vortexSwirl(ctx,w,h,ratio,t,.48);}
		/* Floor: dark stone, copper rings and reflected teal. */
		var fg=ctx.createLinearGradient(0,h*.78,0,h); fg.addColorStop(0,'#2b2b31'); fg.addColorStop(1,'#0d0d13');
		ctx.fillStyle=fg; ctx.fillRect(0,h*.79,w,h*.21);
		[.16,.27,.39,.52].forEach(function(r,j){ctx.strokeStyle=j%2?'rgba(85,230,213,.42)':'rgba(217,166,95,.55)';ctx.lineWidth=2.5*ratio;
			ctx.beginPath();ctx.ellipse(w/2,h*.91,w*r,h*.105*(r*2),0,0,Math.PI*2);ctx.stroke();});
		for(var f=-6;f<=6;f++){ctx.strokeStyle='rgba(255,255,255,.10)';ctx.lineWidth=ratio;ctx.beginPath();ctx.moveTo(w/2+f*w*.025,h*.79);ctx.lineTo(w/2+f*w*.11,h);ctx.stroke();}
		if(!narrow){blueDoor(ctx,w*.035,h*.48,w*.105,h*.34,ratio);}
		/* Scanner screens on brass arms. */
		var sw=w*(narrow?.27:.235), sh=h*.19;
		scannerScreen(ctx,w*.045,h*.20,sw,sh,ratio,t,-1,state.flare);
		scannerScreen(ctx,w*.955-sw,h*.20,sw,sh,ratio,t,1,state.flare);
		/* Central glass column and moving rotor. */
		var cx=w/2, colW=w*(narrow?.20:.155), top=h*.055, base=h*.70;
		orb(ctx,cx,h*.38,colW*(.55+state.flare*.35),'rgba(60,190,205,.38)',.8);
		ctx.fillStyle='#241611'; ctx.beginPath(); ctx.ellipse(cx,top+12*ratio,colW*.78,20*ratio,0,0,Math.PI*2); ctx.fill();
		ctx.strokeStyle='#d9a65f'; ctx.lineWidth=4*ratio; ctx.stroke();
		var glass=ctx.createLinearGradient(cx-colW/2,0,cx+colW/2,0);
		glass.addColorStop(0,'rgba(90,220,225,.16)'); glass.addColorStop(.28,'rgba(180,250,250,.42)'); glass.addColorStop(.55,'rgba(50,150,180,.18)'); glass.addColorStop(1,'rgba(160,235,245,.34)');
		ctx.fillStyle=glass; roundRect(ctx,cx-colW/2,top+14*ratio,colW,base-top,22*ratio); ctx.fill();
		ctx.strokeStyle='rgba(190,250,250,.8)'; ctx.lineWidth=2.5*ratio; ctx.stroke();
		var travel=animated?(.5+.5*Math.sin(t*.0011)):.5;
		var lift=state.lift, rotorY=top+h*(.16+travel*.16-lift*.07);
		/* Inner brass spine, rods and glass rings. */
		ctx.strokeStyle='#8a542c'; ctx.lineWidth=10*ratio; ctx.lineCap='round';
		ctx.beginPath();ctx.moveTo(cx,top+18*ratio);ctx.lineTo(cx,base);ctx.stroke();
		ctx.strokeStyle='#e2a866';ctx.lineWidth=3*ratio;ctx.beginPath();ctx.moveTo(cx-3*ratio,top+18*ratio);ctx.lineTo(cx-3*ratio,base);ctx.stroke();
		[-.38,-.2,.2,.38].forEach(function(x){ctx.strokeStyle='rgba(217,166,95,.85)';ctx.lineWidth=3*ratio;
			ctx.beginPath();ctx.moveTo(cx+colW*x,top+24*ratio);ctx.lineTo(cx+colW*x,base-8*ratio);ctx.stroke();});
		for(var ring=0;ring<6;ring++){var ry=rotorY+ring*h*.072+Math.sin((animated?t*.002:0)+ring)*4*ratio;
			if(ry>base-16*ratio){ry=base-16*ratio-(5-ring)*8*ratio;}
			ctx.strokeStyle=ring%2?'rgba(125,240,240,.95)':'rgba(70,170,255,.95)';ctx.lineWidth=(5+state.flare*3)*ratio;
			ctx.beginPath();ctx.ellipse(cx,ry,colW*(.43+Math.sin(ring)*.025),13*ratio,0,0,Math.PI*2);ctx.stroke();
			ctx.strokeStyle='rgba(255,255,255,.75)';ctx.lineWidth=1.5*ratio;
			ctx.beginPath();ctx.ellipse(cx,ry-3*ratio,colW*.40,11*ratio,0,Math.PI*1.08,Math.PI*1.65);ctx.stroke();}
		orb(ctx,cx,rotorY+h*.13,(18+state.flare*18)*ratio,'rgba(85,230,213,.85)',1);
		/* Rising bubbles of light inside the glass. */
		for(var b=0;b<26;b++){var bp=animated?(((t*.00008)+(b*37%100)/100)%1):(b*37%100)/100;
			ctx.fillStyle=b%4?'rgba(190,255,250,.85)':'rgba(255,205,145,.9)';
			ctx.beginPath();ctx.arc(cx+Math.sin(b*7+bp*9)*colW*.34,base-bp*(base-top-30*ratio),(1.5+b%3)*ratio,0,Math.PI*2);ctx.fill();}
		/* Hexagonal console: copper top, teal panels, controls. */
		var cw=w*(narrow?.72:.58), cy=h*.69, ch=h*.20;
		ctx.fillStyle='rgba(0,0,0,.45)';ctx.beginPath();ctx.ellipse(cx,cy+ch+12*ratio,cw*.55,20*ratio,0,0,Math.PI*2);ctx.fill();
		function hex(y,scale){ctx.beginPath();[[-.34,-1],[.34,-1],[.5,0],[.34,1],[-.34,1],[-.5,0]].forEach(function(p,i){
			var x=cx+p[0]*cw*scale, yy=y+p[1]*h*.055*scale; if(i){ctx.lineTo(x,yy);}else{ctx.moveTo(x,yy);}});ctx.closePath();}
		/* Body facets */
		[[-.5,-.34,'#17394a'],[-.34,.34,'#1d4b5c'],[.34,.5,'#122c3c']].forEach(function(p){
			ctx.fillStyle=p[2];ctx.beginPath();ctx.moveTo(cx+p[0]*cw,cy+(Math.abs(p[0])>.4?0:h*.055));
			ctx.lineTo(cx+p[1]*cw,cy+(Math.abs(p[1])>.4?0:h*.055));ctx.lineTo(cx+p[1]*cw*.86,cy+ch);ctx.lineTo(cx+p[0]*cw*.86,cy+ch);ctx.closePath();ctx.fill();
			ctx.strokeStyle='#0c0908';ctx.lineWidth=3*ratio;ctx.stroke();});
		/* Lit cupboards, vents and rivets */
		[-.27,0,.27].forEach(function(x,j){var px=cx+x*cw-cw*.10,py=cy+h*.085,pw=cw*.20,ph=h*.085;
			ctx.fillStyle=j===1?'rgba(85,230,213,.24)':'rgba(196,122,58,.32)';roundRect(ctx,px,py,pw,ph,8*ratio);ctx.fill();
			ctx.strokeStyle='#d9a65f';ctx.lineWidth=2*ratio;ctx.stroke();
			for(var v=0;v<4;v++){ctx.strokeStyle='rgba(0,0,0,.5)';ctx.beginPath();ctx.moveTo(px+10*ratio,py+12*ratio+v*9*ratio);ctx.lineTo(px+pw-10*ratio,py+12*ratio+v*9*ratio);ctx.stroke();}});
		var topG=ctx.createLinearGradient(cx-cw/2,cy-h*.06,cx+cw/2,cy+h*.06);
		topG.addColorStop(0,'#6e4023');topG.addColorStop(.35,'#d9a65f');topG.addColorStop(.62,'#9a5a34');topG.addColorStop(1,'#e2b478');
		ctx.fillStyle=topG;hex(cy,1);ctx.fill();ctx.strokeStyle='#241611';ctx.lineWidth=4*ratio;ctx.stroke();
		ctx.fillStyle='#17394a';hex(cy,.88);ctx.fill();ctx.strokeStyle='rgba(255,220,175,.65)';ctx.lineWidth=2*ratio;ctx.stroke();
		/* Control wedges, buttons, sliders, dials and levers. */
		[-.36,-.20,.20,.36].forEach(function(x,j){var px=cx+x*cw,py=cy+(j%2?h*.018:-h*.012);
			ctx.fillStyle=j%2?'#24313a':'#3a261a';roundRect(ctx,px-cw*.065,py-16*ratio,cw*.13,32*ratio,7*ratio);ctx.fill();
			ctx.strokeStyle='#d9a65f';ctx.lineWidth=1.8*ratio;ctx.stroke();
			for(var q=0;q<6;q++){ctx.fillStyle=['#55e6d5','#ffb36b','#ff6a55','#7db8ff'][ (q+j)%4 ];
				ctx.beginPath();ctx.arc(px-cw*.04+(q%3)*cw*.04,py-6*ratio+Math.floor(q/3)*13*ratio,4*ratio,0,Math.PI*2);ctx.fill();}});
		[-.43,-.29,.29,.43].forEach(function(x,j){var px=cx+x*cw,py=cy+h*.025, lean=(j<2?-1:1)*(10+state.lift*16)*ratio;
			ctx.strokeStyle='#d7dde2';ctx.lineWidth=4*ratio;ctx.lineCap='round';ctx.beginPath();ctx.moveTo(px,py);ctx.lineTo(px+lean,py-h*.075);ctx.stroke();
			orb(ctx,px+lean,py-h*.078,8*ratio,j%2?'rgba(255,106,85,.95)':'rgba(85,230,213,.95)',1);});
		[-.12,.12].forEach(function(x,j){var px=cx+x*cw,py=cy+h*.01,r=20*ratio;
			ctx.fillStyle='#e8dcc0';ctx.beginPath();ctx.arc(px,py,r,0,Math.PI*2);ctx.fill();ctx.strokeStyle='#8a542c';ctx.lineWidth=4*ratio;ctx.stroke();
			for(var q=0;q<=8;q++){var a=Math.PI*.75+q*Math.PI*1.5/8;ctx.strokeStyle='#3a261a';ctx.lineWidth=1.6*ratio;
				ctx.beginPath();ctx.moveTo(px+Math.cos(a)*r*.72,py+Math.sin(a)*r*.72);ctx.lineTo(px+Math.cos(a)*r*.88,py+Math.sin(a)*r*.88);ctx.stroke();}
			var na=Math.PI*.8+(state.flare*1.2+(animated?Math.sin(t*.001+j)*.18:0));
			ctx.strokeStyle='#c22e20';ctx.lineWidth=3*ratio;ctx.beginPath();ctx.moveTo(px,py);ctx.lineTo(px+Math.cos(na)*r*.78,py+Math.sin(na)*r*.78);ctx.stroke();});
		/* Name plate, shortened rather than clipped when narrow. */
		ctx.fillStyle='#241611';roundRect(ctx,cx-cw*.17,cy+h*.145,cw*.34,24*ratio,7*ratio);ctx.fill();
		ctx.strokeStyle='#d9a65f';ctx.lineWidth=2*ratio;ctx.stroke();
		ctx.fillStyle='#ffdcab';ctx.textAlign='center';ctx.textBaseline='middle';
		ctx.font='700 '+Math.round((narrow?10:12)*ratio)+'px "Share Tech Mono", monospace';
		ctx.fillText(narrow?'CONSOLE':'COSPLAY CONSOLE',cx,cy+h*.145+13*ratio);
		pocketScanner(ctx,w*.83,h*.73,h*.20,ratio,t,state.flare);
		if(state.flare>0){vortexSwirl(ctx,w,h,ratio,t,state.flare*.9);}
		/* One numbered coordinate orb an event on this page. */
		var shown=pageEvents(), slots=slotRatios(Math.max(1,shown.length));
		shown.forEach(function(item,offset){var index=page*perPage+offset;
			coordinateOrb(ctx,w*(.12+slots[offset]*.76),h*.93,Math.min(w*.055,h*.052),
				String(index+1).padStart(2,'0'),index===selected,item.state==='unconfirmed',ratio,t);});
		/* Soft vignette. */
		var vg=ctx.createRadialGradient(cx,h*.48,h*.25,cx,h*.48,Math.max(w,h)*.72);
		vg.addColorStop(0,'rgba(0,0,0,0)');vg.addColorStop(1,'rgba(0,0,0,.42)');ctx.fillStyle=vg;ctx.fillRect(0,0,w,h);
		if(animated){window.requestAnimationFrame(draw);}
	}

	el('ceam-who-events-previous').addEventListener('click', function () {
		page = (page - 1 + pages()) % pages(); selected = page * perPage; runStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(587);
	});
	el('ceam-who-events-next').addEventListener('click', function () {
		page = (page + 1) % pages(); selected = page * perPage; runStarted = 0; lastCycle = Date.now();
		renderEvents(); renderTarget(); if (!animated) { draw(0); } beep(659);
	});
	el('ceam-who-member-next').addEventListener('click', function () {
		if (members.length) { memberIndex = (memberIndex + 1) % members.length; renderMember(); beep(784); }
	});
	el('ceam-who-mode-console').addEventListener('click', function () { setMode('console', true); });
	el('ceam-who-mode-vortex').addEventListener('click', function () { setMode('vortex', true); });
	/* One vortex flight, however it is asked for. The button sits directly under the console room, following the claw lesson, so a phone sees button and animation together. A running flight finishes, paused and empty answer in words, a real flight resets auto cycle, and UNCONFIRMED stays UNCONFIRMED. */
	function startRun() {
		if (animated && runStarted && Date.now() - runStarted < runDuration) { return; }
		if (!events.length) {
			el('ceam-who-status').textContent = 'No coordinates to fly to just now. The console is practising patience.';
			return;
		}
		if (animated) { runStarted = Date.now(); lastCycle = Date.now(); }
		el('ceam-who-status').textContent = animated
			? 'Vortex flight on coordinate ' + String(selected + 1).padStart(2, '0') + ', rotor up and back. Display only' +
				(events[selected].state === 'unconfirmed' ? ', and the coordinates stay UNCONFIRMED.' : '.')
			: 'Animation is paused, so the chosen coordinate stays ringed in the lights.';
		beep(180, 1.1, 920);
	}
	el('ceam-who-run').addEventListener('click', startRun);
	/* Double tap too, the 0.64.1 guarded gesture exactly: short nearly still taps, scroll drag pinch and cancel clear the pair, mouse uses dblclick, one 700ms guard prevents double firing, no single click handler. Button remains primary; canvas stays unfocusable and aria-hidden. */
	function roomRun() {
		var now = Date.now();
		if (now - grabAt < 700) { return; }
		grabAt = now;
		startRun();
	}
	var room = el('ceam-who-console');
	room.addEventListener('dblclick', function (event) {
		if (event.pointerType && event.pointerType !== 'mouse') { return; }
		event.preventDefault();
		roomRun();
	});
	room.addEventListener('pointerdown', function (event) {
		if (event.pointerType === 'mouse') { return; }
		if (tapStart) { tapStart = null; lastTap = null; return; }
		tapStart = { id: event.pointerId, time: Date.now(), x: event.clientX, y: event.clientY };
	});
	room.addEventListener('pointercancel', function () {
		tapStart = null; lastTap = null;
	});
	room.addEventListener('pointerup', function (event) {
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
			roomRun();
			return;
		}
		lastTap = { time: now, x: event.clientX, y: event.clientY };
	});
	el('ceam-who-cycle').addEventListener('click', function () {
		cycling = !cycling && cycleSeconds > 0; lastCycle = Date.now(); setControl('ceam-who-cycle', cycling); beep(659);
	});
	el('ceam-who-animation').addEventListener('click', function () {
		animated = !animated; if (!animated) { runStarted = 0; }
		setControl('ceam-who-animation', animated); draw(performance.now()); beep(587);
	});
	if (settings.sound_allowed) {
		el('ceam-who-sound').hidden = false;
		el('ceam-who-sound').addEventListener('click', function () {
			sound = !sound; setControl('ceam-who-sound', sound); renderFeed(); beep(784);
		});
	}
	el('ceam-who-fullscreen').addEventListener('click', function () {
		if (document.fullscreenElement) { document.exitFullscreen(); }
		else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen(); }
	});
	window.addEventListener('resize', function () { if (!animated) { draw(0); } });

	el('ceam-who-status').textContent = reduced ? 'Reduced motion respected. Animation and auto cycle are paused.' : face().lines[0];
	renderCounts(); renderCharacter(); renderMember(); renderFeed(); renderEvents(); renderTarget();
	setControl('ceam-who-cycle', cycling); setControl('ceam-who-animation', animated); setControl('ceam-who-sound', false);
	el('ceam-who-cycle').disabled = !cycleSeconds;
	clock(); window.setInterval(clock, 1000); draw(performance.now());
}());
