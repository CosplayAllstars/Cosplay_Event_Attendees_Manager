/*
 * Cosplay Allstars event gallery photo popup (0.80.0).
 *
 * Adapted from the Breakfast Review Club published photo
 * popup, by way of the Worthing Carnival History version:
 * native dialog, counter, Close, Previous, Next, caption,
 * Full size, arrow keys, a swipe, Escape or the backdrop,
 * and focus back to the picture that was tapped. No
 * library and no external request beyond the image itself.
 *
 * Grouping comes from the markup, never from a file name
 * or a year. The server marks every gallery picture as
 * a.ceam-gallery-lightbox with data-ceam-gallery-group
 * (for example event-12), data-ceam-gallery-caption and
 * data-ceam-gallery-full, and the href is a real image
 * address. One group is one event, kept in page order, so
 * a hero, the first photos and anything inside a closed
 * See more section are one set and navigation never
 * wanders into another event. A link with no group is a
 * set of one, rather than being pooled with strangers.
 *
 * Duplicates: the same photo twice in one event counts
 * once. Identity is data-ceam-gallery-full where present,
 * otherwise the href, so a hero repeated in the grid, even
 * at a different size, does not inflate the counter or
 * show twice in a row. The first place in page order wins,
 * a blank caption or alt is filled in from the later copy,
 * and tapping either copy opens that one place, with focus
 * returning to the copy actually tapped. The same photo in
 * two different events stays in both, because it belongs
 * to both. The very same link element handed in twice is
 * ignored the second time, and a link is only ever bound
 * once, so no click can open the popup twice.
 *
 * The popup shows the href image, which is the size the
 * server chose for viewing. Full size opens
 * data-ceam-gallery-full, or the href where there is none.
 * If the href image fails to load and a different full
 * address exists, that is tried once before giving up.
 *
 * Without this script, without a native dialog, or for a
 * modified click, a photo stays exactly what the server
 * printed: a plain link to its image.
 */
(function () {
	'use strict';

	function text(value) {
		return String(value || '').replace(/^\s+|\s+$/g, '');
	}

	/* What makes two links the same photo in one event. */
	function photoKey(item) {
		return text(item && item.full) || text(item && item.href);
	}

	/*
	 * One set per named group, page order kept, plus a
	 * binding for every link so a duplicate copy still
	 * opens the place its photo kept. Items are plain
	 * objects with href, full, caption, alt and group, plus
	 * the link itself in the browser, so this grouping can
	 * be tested without a page.
	 */
	function groupPhotos(items) {
		var groups = [];
		var named = Object.create(null);
		var bindings = [];
		var seenLinks = [];
		(items || []).forEach(function (item) {
			if (!item || !text(item.href)) { return; }
			if (item.link) {
				if (seenLinks.indexOf(item.link) !== -1) { return; }
				seenLinks.push(item.link);
			}
			var name = text(item.group);
			var group;
			if (name) {
				if (!named[name]) {
					named[name] = { name: name, photos: [] };
					groups.push(named[name]);
				}
				group = named[name];
			} else {
				/* No group named, so this photo stands alone. */
				group = { name: '', photos: [] };
				groups.push(group);
			}
			var key = photoKey(item);
			var index = -1;
			group.photos.forEach(function (photo, position) {
				if (index === -1 && photo.key === key) { index = position; }
			});
			if (index === -1) {
				index = group.photos.length;
				group.photos.push({
					key: key,
					href: text(item.href),
					full: text(item.full) || text(item.href),
					caption: text(item.caption),
					alt: text(item.alt),
					link: item.link || null
				});
			} else {
				/* First place wins, but never waste real words. */
				if (!group.photos[index].caption) { group.photos[index].caption = text(item.caption); }
				if (!group.photos[index].alt) { group.photos[index].alt = text(item.alt); }
			}
			bindings.push({ link: item.link || null, group: group, index: index });
		});
		return { groups: groups, bindings: bindings };
	}

	/* Previous from the first is the last, and the other way round. */
	function wrapIndex(wanted, length) {
		if (!length) { return 0; }
		return ((wanted % length) + length) % length;
	}

	/*
	 * Words for one photo. The caption the server supplied
	 * wins, credit and all. A real alt text is next. A file
	 * name is not a caption, so an alt that is only a file
	 * name, or a single numbered slug such as a camera file,
	 * falls back to plain words rather than inventing who is
	 * in the picture.
	 */
	function captionFor(photo) {
		var caption = text(photo && photo.caption);
		if (caption) { return caption; }
		var alt = text(photo && photo.alt);
		if (alt
			&& !/\.(?:jpe?g|png|webp|avif|gif)$/i.test(alt)
			&& !(/^[\w-]+$/.test(alt) && /\d/.test(alt))) {
			return alt;
		}
		return 'Cosplay Allstars photo';
	}

	function counterFor(index, length) {
		return (index + 1) + ' of ' + length;
	}

	/*
	 * Only a plain primary click, or Enter on the link,
	 * opens the popup. New tab, new window, middle click
	 * and anything another script has already claimed stay
	 * the browser's, opening the image as asked.
	 */
	function shouldOpen(event) {
		return !!event && !event.defaultPrevented && event.button === 0
			&& !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
	}

	/* Local tests only. In the browser there is no module. */
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = {
			photoKey: photoKey,
			groupPhotos: groupPhotos,
			wrapIndex: wrapIndex,
			captionFor: captionFor,
			counterFor: counterFor,
			shouldOpen: shouldOpen
		};
	}
	if (typeof document === 'undefined') { return; }

	function start() {
		if (typeof window.HTMLDialogElement === 'undefined') { return; }
		if (document.querySelector('dialog.ceam-gallery-dialog')) { return; }

		/*
		 * Marked gallery links only. The logo, menu, banners,
		 * jump links and every other picture on the page are
		 * never touched. A relative full address is resolved
		 * the way the browser resolves the href, so the same
		 * photo is recognised however it was written.
		 */
		var items = [];
		Array.prototype.forEach.call(document.querySelectorAll('a.ceam-gallery-lightbox[href]'), function (link) {
			if (link.getAttribute('data-ceam-gallery-bound')) { return; }
			var thumb = link.querySelector('img');
			var full = text(link.getAttribute('data-ceam-gallery-full'));
			if (full) {
				try { full = new URL(full, document.baseURI).href; } catch (error) { /* Keep it as written. */ }
			}
			items.push({
				href: link.href,
				full: full,
				caption: link.getAttribute('data-ceam-gallery-caption') || '',
				alt: thumb ? (thumb.alt || '') : '',
				group: link.getAttribute('data-ceam-gallery-group') || '',
				link: link
			});
		});
		var found = groupPhotos(items);
		if (!found.bindings.length) { return; }

		/*
		 * The dialog is ceam-gallery-dialog, not
		 * ceam-gallery-lightbox: that name belongs to the
		 * links, and sharing it would style the popup as a
		 * thumbnail.
		 */
		var dialog = document.createElement('dialog');
		dialog.className = 'ceam-gallery-dialog';
		dialog.setAttribute('aria-label', 'Photo');

		var inner = document.createElement('div');
		inner.className = 'ceam-gallery-dialog-inner';

		var top = document.createElement('div');
		top.className = 'ceam-gallery-dialog-top';
		var counter = document.createElement('span');
		counter.className = 'ceam-gallery-dialog-counter';
		counter.setAttribute('aria-live', 'polite');
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'ceam-gallery-dialog-button ceam-gallery-dialog-close ceam-button ceam-button--neutral';
		close.textContent = 'Close';
		close.setAttribute('aria-label', 'Close photo');
		top.appendChild(counter);
		top.appendChild(close);

		var stage = document.createElement('div');
		stage.className = 'ceam-gallery-dialog-stage';
		var image = document.createElement('img');
		image.className = 'ceam-gallery-dialog-image';
		var problem = document.createElement('p');
		problem.className = 'ceam-gallery-dialog-problem';
		problem.hidden = true;
		problem.textContent = 'That image could not be loaded here. Full size below opens the original.';
		stage.appendChild(image);
		stage.appendChild(problem);

		var bottom = document.createElement('div');
		bottom.className = 'ceam-gallery-dialog-bottom';
		var previous = document.createElement('button');
		previous.type = 'button';
		previous.className = 'ceam-gallery-dialog-button ceam-gallery-dialog-previous ceam-button ceam-button--primary';
		previous.textContent = 'Previous';
		previous.setAttribute('aria-label', 'Previous photo');
		var caption = document.createElement('p');
		caption.className = 'ceam-gallery-dialog-caption';
		var original = document.createElement('a');
		original.className = 'ceam-gallery-dialog-original';
		original.textContent = 'Full size';
		original.setAttribute('aria-label', 'Open the full size photo');
		var next = document.createElement('button');
		next.type = 'button';
		next.className = 'ceam-gallery-dialog-button ceam-gallery-dialog-next ceam-button ceam-button--secondary';
		next.textContent = 'Next';
		next.setAttribute('aria-label', 'Next photo');
		bottom.appendChild(previous);
		bottom.appendChild(caption);
		bottom.appendChild(original);
		bottom.appendChild(next);

		inner.appendChild(top);
		inner.appendChild(stage);
		inner.appendChild(bottom);
		dialog.appendChild(inner);
		document.body.appendChild(dialog);

		/* The event clicked is the whole set, until it is closed. */
		var photos = [];
		var index = 0;
		var opener = null;
		var triedFull = false;

		function show(wanted) {
			if (!photos.length) { return; }
			index = wrapIndex(wanted, photos.length);
			var photo = photos[index];
			var words = captionFor(photo);
			triedFull = false;
			problem.hidden = true;
			image.hidden = false;
			image.alt = words;
			image.src = photo.href;
			// Text only, never markup.
			caption.textContent = words;
			counter.textContent = counterFor(index, photos.length);
			original.href = photo.full || photo.href;
			previous.hidden = photos.length < 2;
			next.hidden = photos.length < 2;
		}

		image.addEventListener('error', function () {
			var photo = photos[index];
			if (photo && !triedFull && photo.full && photo.full !== photo.href) {
				triedFull = true;
				image.src = photo.full;
				return;
			}
			image.hidden = true;
			problem.hidden = false;
		});
		close.addEventListener('click', function () { dialog.close(); });
		previous.addEventListener('click', function () { show(index - 1); });
		next.addEventListener('click', function () { show(index + 1); });

		// A tap on the dark backdrop, or on the empty stage
		// around the picture, closes. The picture and the
		// controls themselves never do. Escape is the native
		// dialog's own, so it works exactly as the browser says.
		dialog.addEventListener('click', function (event) {
			if (event.target === dialog || event.target === inner || event.target === stage) {
				dialog.close();
			}
		});
		dialog.addEventListener('keydown', function (event) {
			if (photos.length < 2) { return; }
			if (event.key === 'ArrowLeft') { event.preventDefault(); show(index - 1); }
			if (event.key === 'ArrowRight') { event.preventDefault(); show(index + 1); }
		});
		dialog.addEventListener('close', function () {
			image.removeAttribute('src');
			/*
			 * Focus goes back to the picture that was tapped,
			 * which was visible when it was tapped, even where
			 * navigation went on into a closed See more set, and
			 * even where that copy was a duplicate.
			 */
			if (opener && opener.focus) { opener.focus(); }
			opener = null;
			photos = [];
		});

		// A plain horizontal swipe on the picture, nothing
		// clever: a short or mostly vertical touch is left alone.
		var touchX = null;
		var touchY = null;
		stage.addEventListener('touchstart', function (event) {
			if (event.touches.length === 1) {
				touchX = event.touches[0].clientX;
				touchY = event.touches[0].clientY;
			}
		}, { passive: true });
		stage.addEventListener('touchend', function (event) {
			if (touchX === null || !event.changedTouches.length || photos.length < 2) { return; }
			var across = event.changedTouches[0].clientX - touchX;
			var down = event.changedTouches[0].clientY - touchY;
			touchX = null;
			touchY = null;
			if (Math.abs(across) < 50 || Math.abs(across) < Math.abs(down)) { return; }
			show(across < 0 ? index + 1 : index - 1);
		}, { passive: true });

		found.bindings.forEach(function (binding) {
			if (!binding.link) { return; }
			binding.link.setAttribute('data-ceam-gallery-bound', '1');
			binding.link.addEventListener('click', function (event) {
				if (!shouldOpen(event)) { return; }
				if (typeof dialog.showModal !== 'function') { return; }
				event.preventDefault();
				opener = binding.link;
				photos = binding.group.photos;
				show(binding.index);
				if (!dialog.open) { dialog.showModal(); }
				close.focus();
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();

/*
 * Gallery card modals (0.94.3): a card's View photos
 * button opens that event's modal, a native dialog
 * holding the event's whole photo grid. The Close
 * button, Escape (the browser's own) or a click on the
 * backdrop closes it, and focus returns to the button.
 * Without this script the button does nothing, and the
 * same photos stay reachable on the event's own page,
 * so nothing is lost.
 */
(function () {
	'use strict';

	function start() {
		if (!window.HTMLDialogElement) { return; }
		Array.prototype.forEach.call(document.querySelectorAll('[data-ceam-gallery-open]'), function (button) {
			button.addEventListener('click', function () {
				var dialog = document.getElementById(button.getAttribute('data-ceam-gallery-open'));
				if (dialog && !dialog.open) { dialog.showModal(); }
			});
		});
		Array.prototype.forEach.call(document.querySelectorAll('[data-ceam-gallery-close]'), function (button) {
			button.addEventListener('click', function () {
				var dialog = button.closest('dialog');
				if (dialog) { dialog.close(); }
			});
		});
		Array.prototype.forEach.call(document.querySelectorAll('dialog.ceam-gallery-modal'), function (dialog) {
			dialog.addEventListener('click', function (event) {
				if (event.target === dialog) { dialog.close(); }
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
