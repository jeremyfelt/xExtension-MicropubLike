'use strict';

/* Adds a heart to each article's footer, after the star, and to Reader
 * Layout's article bar when that extension is on. A heart posts its article
 * to the micropub controller, which likes it on the user's site and labels it. */
(function start() {
	const context = window.context;
	if (!context) {
		// FreshRSS loads main.js async, so it can run after this file.
		document.addEventListener('freshrss:globalContextLoaded', start, { once: true });
		return;
	}
	if (context.anonymous) {
		return;
	}

	const strings = Object.assign({
		like: 'Like on your site',
		liked: 'Liked on your site',
		failed: 'The like failed.',
	}, context.extensions && context.extensions.micropub_like);

	const HEART = 'M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7z';
	const heart = (fill, stroke) => 'data:image/svg+xml,' + encodeURIComponent(
		`<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="${fill}" stroke="${stroke}" stroke-width="2" stroke-linejoin="round"><path d="${HEART}"/></svg>`);
	const ICON_OFF = heart('none', '#666');
	const ICON_ON = heart('#d63a4a', '#d63a4a');

	// The most IDs one state request sends. It matches MAX_IDS in the controller.
	const CHUNK = 200;

	const liked = new Map();
	const asked = new Set();
	const busy = new Set();

	const barButton = document.createElement('button');
	barButton.type = 'button';
	barButton.className = 'btn ml-like';
	barButton.dataset.micropubLike = '';

	function paint(button) {
		const id = button.dataset.micropubLike;
		const on = liked.get(id) === true;
		const label = on ? strings.liked : strings.like;

		button.setAttribute('aria-pressed', String(on));
		button.setAttribute('aria-label', label);
		button.title = label;
		button.disabled = busy.has(id);

		const glyph = button.querySelector('.icon');
		if (glyph instanceof HTMLImageElement) {
			glyph.src = on ? ICON_ON : ICON_OFF;
			glyph.alt = on ? '♥' : '♡';
		} else if (glyph) {
			glyph.textContent = on ? '♥' : '♡';
		}
	}

	function refresh(id) {
		document.querySelectorAll(`[data-micropub-like="${ id }"]`).forEach(paint);
	}

	function notify(message) {
		const box = document.getElementById('notification');
		if (box && typeof window.openNotification === 'function') {
			// openNotification sets innerHTML, and the message can quote the endpoint's reply.
			const text = document.createElement('span');
			text.textContent = message;
			// It returns false, and shows nothing, while another notification is open.
			if (window.openNotification(text.innerHTML, 'bad') !== false) {
				box.classList.add('micropub-like-notice');
				return;
			}
		}
		window.alert(message);
	}

	function addFooterHeart(flux) {
		const id = flux.dataset.entry;
		const list = flux.querySelector('ul.horizontal-list.bottom');
		if (!id || !list || list.querySelector('.micropub-like')) {
			return;
		}

		// Match the star, which is an emoji when the user turns icons into emojis.
		const star = list.querySelector('.bookmark .icon');
		const glyph = document.createElement(star && star.tagName === 'SPAN' ? 'span' : 'img');
		glyph.className = 'icon';

		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'as-link item-element';
		button.dataset.micropubLike = id;
		button.append(glyph);

		const item = document.createElement('li');
		item.className = 'item manage micropub-like';
		item.append(button);

		const anchor = list.querySelector('.bookmark') || list.querySelector('.read');
		const after = anchor ? anchor.closest('li') : null;
		if (after) {
			after.after(item);
		} else {
			list.prepend(item);
		}

		paint(button);
	}

	function syncBar() {
		const bar = document.querySelector('.rl-article-bar');
		if (!bar) {
			return;
		}

		if (!bar.contains(barButton)) {
			const star = bar.querySelector('.rl-star');
			if (star) {
				star.after(barButton);
			} else {
				bar.prepend(barButton);
			}
		}

		const active = document.querySelector('#stream .flux.active');
		barButton.dataset.micropubLike = active && active.dataset.entry ? active.dataset.entry : '';
		paint(barButton);
	}

	async function lookup(ids) {
		try {
			const response = await fetch(`./?c=micropub&a=state&ids=${ ids.join(',') }`, { credentials: 'same-origin' });
			const data = response.ok ? await response.json() : null;
			if (!data || !Array.isArray(data.liked)) {
				return;
			}

			const on = new Set(data.liked.map(String));
			ids.forEach((id) => {
				if (!liked.has(id)) {
					liked.set(id, on.has(id));
				}
				refresh(id);
			});
		} catch {
			// The hearts stay empty. A like still checks the label server-side.
		}
	}

	let timer = 0;
	function scan() {
		timer = 0;
		const ids = [];

		document.querySelectorAll('.flux[data-entry]').forEach((flux) => {
			addFooterHeart(flux);
			const id = flux.dataset.entry;
			if (!asked.has(id)) {
				asked.add(id);
				ids.push(id);
			}
		});
		syncBar();

		for (let i = 0; i < ids.length; i += CHUNK) {
			lookup(ids.slice(i, i + CHUNK));
		}
	}

	async function like(id) {
		if (!id || liked.get(id) === true || busy.has(id)) {
			return;
		}

		busy.add(id);
		refresh(id);

		const body = new FormData();
		body.append('_csrf', context.csrf);
		body.append('id', id);

		try {
			const response = await fetch('./?c=micropub&a=like', { method: 'POST', body, credentials: 'same-origin' });
			const data = await response.json().catch(() => ({}));
			if (!response.ok || data.liked !== true) {
				notify(data.error || `${ strings.failed } (${ response.status })`);
				return;
			}
			liked.set(id, true);
		} catch {
			notify(strings.failed);
		} finally {
			busy.delete(id);
			refresh(id);
		}
	}

	document.addEventListener('click', (event) => {
		const button = event.target instanceof Element ? event.target.closest('[data-micropub-like]') : null;
		if (button) {
			event.preventDefault();
			like(button.dataset.micropubLike);
		}
	});

	scan();
	// The global view adopts articles into its panel, and "load more" appends them to the stream.
	new MutationObserver(() => {
		timer = timer || window.setTimeout(scan, 50);
	}).observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class'] });
}());
