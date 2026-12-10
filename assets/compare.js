/**
 * RT Compare — batch saves so rapid clicks do not overwrite each other.
 */
(function () {
	'use strict';

	var STORAGE_KEY = 'rt_compare_ids';
	var data = window.rtCompareData || {};
	var labels = data.labels || {};
	var max = parseInt(data.max, 10) || 4;
	var ids = mergeIds(toIdList(data.ids), readLocal());
	var itemsById = {};
	var pendingAdds = {};
	var pendingRemoves = {};
	var flushTimer = null;
	var flushing = false;

	toIdList(data.items).forEach(function (item) {
		if (item && item.id) {
			itemsById[item.id] = item;
		}
	});

	function syncUrl() {
		return data.syncUrl || '/wp-json/rt-compare/v1/sync';
	}

	function productsUrl(list) {
		var base = data.productsUrl || '/wp-json/rt-compare/v1/products';
		return base + (base.indexOf('?') === -1 ? '?' : '&') + 'ids=' + list.join(',');
	}

	function toIdList(value) {
		if (Array.isArray(value)) {
			return value;
		}
		if (value && typeof value === 'object') {
			return Object.keys(value).map(function (key) {
				return value[key];
			});
		}
		return [];
	}

	function mergeIds() {
		var merged = [];
		var seen = {};
		var i;

		for (i = 0; i < arguments.length; i += 1) {
			toIdList(arguments[i]).forEach(function (value) {
				var id = parseInt(value && value.id ? value.id : value, 10);
				if (id && !seen[id]) {
					seen[id] = true;
					merged.push(id);
				}
			});
		}

		return merged;
	}

	function readLocal() {
		try {
			var parsed = JSON.parse(window.localStorage.getItem(STORAGE_KEY) || '[]');
			return Array.isArray(parsed) ? parsed : [];
		} catch (error) {
			return [];
		}
	}

	function writeLocal(next) {
		try {
			window.localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
		} catch (error) {
			// Ignore private-mode quota errors.
		}
	}

	function hasId(id) {
		return ids.indexOf(id) !== -1;
	}

	function setIds(next) {
		ids = mergeIds(next || []).slice(0, max);
		writeLocal(ids);
	}

	function setButtonState(button, inList) {
		var labelEl = button.querySelector('.rt-compare-button__label');
		var add = labels.add || 'Compare';
		var remove = labels.remove || 'Remove from compare';
		var saved = labels.saved || 'In compare';

		button.classList.toggle('is-active', !!inList);
		button.setAttribute('aria-pressed', inList ? 'true' : 'false');
		button.setAttribute('aria-label', inList ? remove : add);

		if (labelEl) {
			labelEl.textContent = inList ? saved : add;
		}
	}

	function syncAllButtons() {
		document.querySelectorAll('[data-rt-compare]').forEach(function (button) {
			var id = parseInt(button.getAttribute('data-rt-compare'), 10);
			if (id) {
				setButtonState(button, hasId(id));
			}
		});
	}

	function countLabel(n) {
		var tpl = n === 1 ? (data.countOne || '%d item') : (data.countMany || '%d items');
		return tpl.replace('%d', String(n));
	}

	function updateCount() {
		document.querySelectorAll('[data-rt-compare-count]').forEach(function (el) {
			el.textContent = countLabel(ids.length);
		});
	}

	function showNotice(message) {
		var el = document.querySelector('[data-rt-compare-notice]');
		if (!el || !message) {
			return;
		}
		el.textContent = message;
		el.hidden = false;
		window.setTimeout(function () {
			el.hidden = true;
		}, 3200);
	}

	function escapeHtml(value) {
		return String(value || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function barItemHtml(item) {
		var id = parseInt(item.id, 10);
		var title = escapeHtml(item.title || '');
		var url = escapeHtml(item.permalink || '#');
		var image = item.image
			? '<img src="' + escapeHtml(item.image) + '" alt="' + title + '" width="48" height="48" />'
			: '';
		var removeLabel = (labels.remove || 'Remove from compare') + ': ' + title;

		return (
			'<li class="rt-compare-bar__item" data-rt-compare-item="' + id + '">' +
				'<a class="rt-compare-bar__thumb" href="' + url + '">' + image + '</a>' +
				'<button type="button" class="rt-compare-bar__remove" data-rt-compare-remove="' + id + '" aria-label="' + removeLabel + '">&times;</button>' +
			'</li>'
		);
	}

	function renderBar() {
		var bar = document.querySelector('[data-rt-compare-bar]');
		if (!bar) {
			return;
		}

		var list = bar.querySelector('[data-rt-compare-bar-list]');
		if (list) {
			list.innerHTML = ids.map(function (id) {
				return itemsById[id] ? barItemHtml(itemsById[id]) : '';
			}).join('');
		}

		bar.hidden = ids.length === 0;
		document.body.classList.toggle('rt-compare-bar-open', ids.length > 0 && !data.isPage);
		updateCount();
	}

	function updatePage(productId, inList) {
		var page = document.querySelector('[data-rt-compare-page]');
		if (!page) {
			return;
		}

		if (!inList) {
			page.querySelectorAll('[data-rt-compare-item="' + productId + '"]').forEach(function (cell) {
				cell.remove();
			});
		}

		updateCount();

		var grid = page.querySelector('[data-rt-compare-grid]');
		var empty = page.querySelector('.rt-compare__empty');
		var toolbar = page.querySelector('.rt-compare__toolbar');
		var remaining = page.querySelectorAll('thead [data-rt-compare-item]').length;

		if (remaining === 0 && ids.length > 0) {
			window.location.reload();
			return;
		}

		if (toolbar) {
			toolbar.hidden = remaining === 0;
		}
		if (grid) {
			grid.hidden = remaining === 0;
		}
		if (empty) {
			empty.hidden = remaining !== 0;
		}

		if (remaining === 0) {
			window.location.reload();
		}
	}

	function applyState(productId, inList) {
		if (inList) {
			setIds(mergeIds([productId], ids));
		} else {
			setIds(
				ids.filter(function (id) {
					return id !== productId;
				})
			);
		}

		syncAllButtons();
		renderBar();
		updatePage(productId, hasId(productId));
	}

	function parseJson(text) {
		try {
			return JSON.parse(text);
		} catch (error) {
			return null;
		}
	}

	function keysToIds(map) {
		return Object.keys(map).map(function (key) {
			return parseInt(key, 10);
		}).filter(Boolean);
	}

	function rememberItems(items) {
		toIdList(items).forEach(function (item) {
			if (item && item.id) {
				itemsById[parseInt(item.id, 10)] = item;
			}
		});
	}

	function postSync(add, remove) {
		return fetch(syncUrl(), {
			method: 'POST',
			credentials: 'include',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': data.restNonce || '',
			},
			body: JSON.stringify({
				add: add,
				remove: remove,
			}),
		}).then(function (response) {
			return response.text().then(function (text) {
				var json = parseJson(text);
				if (!json || json.success !== true || !json.data) {
					throw new Error('sync');
				}
				return json;
			});
		});
	}

	function fetchMissingItems() {
		var missing = ids.filter(function (id) {
			return !itemsById[id];
		});

		if (!missing.length) {
			renderBar();
			return;
		}

		fetch(productsUrl(missing), {
			credentials: 'include',
			headers: {
				'X-WP-Nonce': data.restNonce || '',
			},
		})
			.then(function (response) {
				return response.text().then(function (text) {
					return parseJson(text);
				});
			})
			.then(function (json) {
				if (json && json.data && json.data.items) {
					rememberItems(json.data.items);
				}
				renderBar();
			})
			.catch(function () {
				renderBar();
			});
	}

	function flush() {
		if (flushing) {
			scheduleFlush(80);
			return;
		}

		var add = keysToIds(pendingAdds);
		var remove = keysToIds(pendingRemoves);
		pendingAdds = {};
		pendingRemoves = {};

		if (!add.length && !remove.length) {
			return;
		}

		flushing = true;
		postSync(add, remove)
			.then(function (json) {
				rememberItems(json.data.items);
				setIds(json.data.ids);
				syncAllButtons();
				renderBar();
				if (json.data.skipped) {
					showNotice(labels.max || 'You can compare up to ' + max + ' products.');
				}
			})
			.catch(function () {
				add.forEach(function (id) {
					pendingAdds[id] = true;
				});
				remove.forEach(function (id) {
					pendingRemoves[id] = true;
				});
				scheduleFlush(400);
			})
			.finally(function () {
				flushing = false;
			});
	}

	function scheduleFlush(delay) {
		if (flushTimer) {
			window.clearTimeout(flushTimer);
		}
		flushTimer = window.setTimeout(flush, delay || 150);
	}

	function queue(productId, inList) {
		if (inList) {
			delete pendingRemoves[productId];
			pendingAdds[productId] = true;
		} else {
			delete pendingAdds[productId];
			pendingRemoves[productId] = true;
		}
		scheduleFlush(150);
	}

	function toggle(button) {
		var productId = parseInt(button.getAttribute('data-rt-compare'), 10);
		if (!productId) {
			return;
		}

		var nextIn = !hasId(productId);
		if (nextIn && ids.length >= max) {
			showNotice(labels.max || 'You can compare up to ' + max + ' products.');
			var bar = document.querySelector('[data-rt-compare-bar]');
			if (bar) {
				bar.hidden = false;
			}
			return;
		}

		applyState(productId, nextIn);
		queue(productId, nextIn);
		if (nextIn) {
			fetchMissingItems();
		}
	}

	function syncMissingFromLocal() {
		var serverIds = toIdList(data.ids);
		var missing = ids.filter(function (id) {
			return serverIds.indexOf(id) === -1;
		});

		if (!missing.length) {
			return;
		}

		postSync(missing, []).then(function (json) {
			rememberItems(json.data.items);
			var next = mergeIds(json.data.ids);
			setIds(next);
			syncAllButtons();
			renderBar();
			if (data.isPage && next.length !== serverIds.length) {
				window.location.reload();
			}
		});
	}

	function removeItem(productId) {
		if (!productId || !hasId(productId)) {
			return;
		}

		applyState(productId, false);
		queue(productId, false);
	}

	function clearAll() {
		if (!ids.length) {
			return;
		}

		var current = ids.slice();
		current.forEach(function (id) {
			pendingRemoves[id] = true;
			delete pendingAdds[id];
		});
		setIds([]);
		syncAllButtons();
		renderBar();
		scheduleFlush(50);

		if (data.isPage) {
			window.location.reload();
		}
	}

	document.addEventListener('click', function (event) {
		var clearBtn = event.target.closest('[data-rt-compare-clear]');
		if (clearBtn) {
			event.preventDefault();
			event.stopPropagation();
			clearAll();
			return;
		}

		var removeBtn = event.target.closest('[data-rt-compare-remove]');
		if (removeBtn) {
			event.preventDefault();
			event.stopPropagation();
			removeItem(parseInt(removeBtn.getAttribute('data-rt-compare-remove'), 10));
			return;
		}

		var button = event.target.closest('[data-rt-compare]');
		if (!button) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();
		toggle(button);
	});

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			syncAllButtons();
			fetchMissingItems();
			syncMissingFromLocal();
		});
	} else {
		syncAllButtons();
		fetchMissingItems();
		syncMissingFromLocal();
	}
})();
