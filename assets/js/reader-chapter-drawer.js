(function () {
	'use strict';

	var CHUNK_SIZE = 100;
	var ORDER_STORAGE_KEY = 'idn_toc_order_v1';

	function resolveConfig() {
		var cfg = window.IDN_READER_TOC || {};

		var ajaxUrl = cfg.ajaxUrl || window.ajaxurl || '/wp-admin/admin-ajax.php';

		var mangaId = parseInt(cfg.mangaId, 10) || 0;
		if (!mangaId && document.body) {
			var bodyMatch = document.body.className.match(/\bpostid-(\d+)\b/);
			if (bodyMatch) {
				mangaId = parseInt(bodyMatch[1], 10) || 0;
			}
		}
		if (!mangaId) {
			var shortlink = document.querySelector('link[rel="shortlink"]');
			if (shortlink && shortlink.href) {
				var slMatch = shortlink.href.match(/[?&]p=(\d+)/);
				if (slMatch) mangaId = parseInt(slMatch[1], 10) || 0;
			}
		}
		if (!mangaId) {
			var hiddenId = document.querySelector('input[name="manga_id"], [data-manga-id]');
			if (hiddenId) {
				mangaId = parseInt(hiddenId.value || hiddenId.getAttribute('data-manga-id'), 10) || 0;
			}
		}

		var crumbLinks = document.querySelectorAll('.c-breadcrumb ol.breadcrumb li a');
		var lastCrumb = crumbLinks.length ? crumbLinks[crumbLinks.length - 1] : null;

		var novelTitle = cfg.novelTitle || (lastCrumb ? lastCrumb.textContent.trim() : 'Daftar Chapter');
		var novelUrl = cfg.novelUrl || (lastCrumb ? lastCrumb.href : '');

		return {
			ajaxUrl: ajaxUrl,
			mangaId: mangaId,
			novelTitle: novelTitle,
			novelUrl: novelUrl
		};
	}

	var state = {
		initialized: false,
		loaded: false,
		loading: false,
		error: '',
		chaptersAsc: [],
		novelTitle: 'Daftar Chapter',
		novelUrl: '',
		order: 'asc',
		unreadOnly: false,
		activeChunk: 0,
		query: '',
		currentSlug: '',
		currentIndexAsc: -1,
		readSet: new Set()
	};

	var ui = {};

	try {
		var savedOrder = localStorage.getItem(ORDER_STORAGE_KEY);
		if (savedOrder === 'asc' || savedOrder === 'desc') {
			state.order = savedOrder;
		}
	} catch (e) {}

	function getCurrentChapterSlug() {
		var parts = window.location.pathname.replace(/^\/+|\/+$/g, '').split('/');
		if (parts.length >= 2) {
			try {
				return decodeURIComponent(parts[parts.length - 1]).toLowerCase();
			} catch (e) {
				return parts[parts.length - 1].toLowerCase();
			}
		}
		return '';
	}

	function loadReadHistory() {
		state.readSet = new Set();
		try {
			var arr = JSON.parse(localStorage.getItem('idn_read_chapters') || '[]');
			if (Array.isArray(arr)) {
				arr.forEach(function (p) {
					if (typeof p === 'string') {
						state.readSet.add(p.replace(/\/+$/, '').toLowerCase());
					}
				});
			}
		} catch (e) {}
	}

	function isChapterRead(ch) {
		if (!ch || !ch.url) return false;
		try {
			var path = new URL(ch.url, window.location.origin).pathname.replace(/\/+$/, '').toLowerCase();
			return state.readSet.has(path);
		} catch (e) {
			return false;
		}
	}

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function formatBadgeNum(ch, fallbackPos) {
		if (ch && typeof ch.num === 'number') {
			if (ch.num === -1) return 'PRO';
			if (ch.num >= 999999) return 'EPI';
			if (ch.num >= 0) return String(ch.num);
		}
		return '#' + fallbackPos;
	}

	function formatRangeNum(ch, fallbackPos) {
		if (ch && typeof ch.num === 'number' && ch.num >= 0 && ch.num < 999999) {
			return String(ch.num);
		}
		return String(fallbackPos);
	}

	function getOrderedChapters() {
		return state.order === 'desc' ? state.chaptersAsc.slice().reverse() : state.chaptersAsc;
	}

	function detectCurrentChapter() {
		state.currentSlug = getCurrentChapterSlug();
		state.currentIndexAsc = -1;

		for (var i = 0; i < state.chaptersAsc.length; i++) {
			var slug = String(state.chaptersAsc[i].slug || '').toLowerCase();
			if (slug && slug === state.currentSlug) {
				state.currentIndexAsc = i;
				return;
			}
		}

		var heading = document.querySelector('#chapter-heading, .c-breadcrumb ol.breadcrumb li.active');
		var headingText = heading ? heading.textContent.trim().toLowerCase() : '';
		if (headingText) {
			for (var j = 0; j < state.chaptersAsc.length; j++) {
				if (String(state.chaptersAsc[j].name || '').trim().toLowerCase() === headingText) {
					state.currentIndexAsc = j;
					return;
				}
			}
		}
	}

	function getCurrentOrderedIndex() {
		if (state.currentIndexAsc < 0) return -1;
		return state.order === 'desc'
			? (state.chaptersAsc.length - 1) - state.currentIndexAsc
			: state.currentIndexAsc;
	}

	function closeEverySheet() {
		document.querySelectorAll('.idn-bottom-sheet.is-open').forEach(function (el) {
			el.classList.remove('is-open');
			el.setAttribute('aria-hidden', 'true');
		});
		document.querySelectorAll('.idn-bar-btn.is-active').forEach(function (btn) {
			btn.classList.remove('is-active');
		});
		var backdrop = document.getElementById('idn-sheet-backdrop');
		if (backdrop) backdrop.classList.remove('is-open');
		document.body.classList.remove('idn-toc-open');
	}

	function updateControlStates() {
		if (!ui.sortBtn || !ui.unreadBtn) return;
		ui.sortBtn.textContent = state.order === 'asc' ? '⇅ 1→Akhir' : '⇅ Terbaru';
		ui.unreadBtn.classList.toggle('is-active', state.unreadOnly);
	}

	function scrollActiveIntoView(instant) {
		requestAnimationFrame(function () {
			if (!ui.listEl) return;
			var activeCard = ui.listEl.querySelector('.idn-toc-card.is-current');
			if (activeCard) {
				activeCard.scrollIntoView({
					block: 'center',
					behavior: instant ? 'auto' : 'smooth'
				});
			}
			var activePill = ui.rangesWrap ? ui.rangesWrap.querySelector('.idn-toc-range-pill.is-active') : null;
			if (activePill) {
				activePill.scrollIntoView({
					inline: 'center',
					block: 'nearest',
					behavior: 'auto'
				});
			}
		});
	}

	function syncChunkToCurrent() {
		var ordIdx = getCurrentOrderedIndex();
		state.activeChunk = ordIdx >= 0 ? Math.floor(ordIdx / CHUNK_SIZE) : 0;
	}

	function renderRanges(ordered) {
		var total = ordered.length;
		var totalChunks = Math.ceil(total / CHUNK_SIZE);

		if (state.query !== '' || state.unreadOnly || totalChunks <= 1) {
			ui.rangesWrap.classList.add('is-hidden');
			ui.rangesWrap.innerHTML = '';
			return;
		}

		ui.rangesWrap.classList.remove('is-hidden');
		var frag = document.createDocumentFragment();

		for (var c = 0; c < totalChunks; c++) {
			var startIdx = c * CHUNK_SIZE;
			var endIdx = Math.min(total - 1, startIdx + CHUNK_SIZE - 1);
			var firstNum = formatRangeNum(ordered[startIdx], startIdx + 1);
			var lastNum = formatRangeNum(ordered[endIdx], endIdx + 1);

			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'idn-toc-range-pill' + (c === state.activeChunk ? ' is-active' : '');
			btn.dataset.chunk = String(c);
			btn.textContent = firstNum + '–' + lastNum;
			frag.appendChild(btn);
		}

		ui.rangesWrap.innerHTML = '';
		ui.rangesWrap.appendChild(frag);
	}

	function buildCardHtml(ch, isCurrent, fallbackPos) {
		var isRead = !isCurrent && isChapterRead(ch);
		var cls = 'idn-toc-card';
		if (isCurrent) cls += ' is-current';
		else if (isRead) cls += ' is-read';

		var rightBadge = '';
		if (isCurrent) {
			rightBadge = '<span class="idn-toc-live-pill"><span class="idn-toc-pulse"></span>Aktif</span>';
		} else if (isRead) {
			rightBadge = '<span class="idn-toc-read-mark">✓ Dibaca</span>';
		}

		var extHtml = ch.ext ? '<span class="idn-toc-card__ext">' + escapeHtml(ch.ext) + '</span>' : '';

		return (
			'<a href="' + escapeHtml(ch.url) + '" class="' + cls + '">' +
				'<span class="idn-toc-num">' + escapeHtml(formatBadgeNum(ch, fallbackPos)) + '</span>' +
				'<span class="idn-toc-card__body">' +
					'<span class="idn-toc-card__name">' + escapeHtml(ch.name) + '</span>' +
					extHtml +
				'</span>' +
				rightBadge +
			'</a>'
		);
	}

	function renderAll(shouldCenterCurrent) {
		if (!state.initialized) return;
		updateControlStates();

		if (state.loading) {
			ui.eyebrowEl.textContent = 'Daftar Isi';
			ui.progLeftEl.textContent = 'Memuat seluruh daftar chapter...';
			ui.progPctEl.textContent = '';
			ui.progFillEl.style.width = '0%';
			ui.rangesWrap.classList.add('is-hidden');
			ui.listEl.innerHTML = '<div class="idn-toc-state">Mengambil daftar chapter...</div>';
			return;
		}

		if (state.error) {
			ui.progLeftEl.textContent = 'Gagal memuat daftar chapter';
			ui.progPctEl.textContent = '';
			ui.rangesWrap.classList.add('is-hidden');
			ui.listEl.innerHTML =
				'<div class="idn-toc-state">' +
					'<div>' + escapeHtml(state.error) + '</div>' +
					'<button type="button" class="idn-toc-retry-btn" id="idn-toc-retry-btn">Muat Ulang</button>' +
				'</div>';
			return;
		}

		var ordered = getOrderedChapters();
		var total = ordered.length;
		var totalFmt = total.toLocaleString('id-ID');

		ui.titleEl.textContent = state.novelTitle;
		if (state.novelUrl) ui.infoLink.href = state.novelUrl;
		ui.eyebrowEl.textContent = 'Daftar Isi · ' + totalFmt + ' Bab';

		if (state.currentIndexAsc >= 0 && total > 0) {
			var pct = Math.round(((state.currentIndexAsc + 1) / total) * 100);
			ui.progLeftEl.textContent = 'Posisi: Bab ' + (state.currentIndexAsc + 1).toLocaleString('id-ID') + ' dari ' + totalFmt;
			ui.progPctEl.textContent = pct + '%';
			ui.progFillEl.style.width = pct + '%';
			ui.jumpBtn.style.display = '';
		} else {
			ui.progLeftEl.textContent = totalFmt + ' chapter tersedia';
			ui.progPctEl.textContent = '';
			ui.progFillEl.style.width = '0%';
			ui.jumpBtn.style.display = 'none';
		}

		if (total === 0) {
			ui.rangesWrap.classList.add('is-hidden');
			ui.listEl.innerHTML = '<div class="idn-toc-state">Belum ada chapter tersedia.</div>';
			return;
		}

		var kw = state.query.trim().toLowerCase();
		ui.searchClear.classList.toggle('is-visible', kw.length > 0);
		renderRanges(ordered);

		var currentId = state.currentIndexAsc >= 0 ? state.chaptersAsc[state.currentIndexAsc].id : -1;
		var currentSlug = state.currentSlug;

		function isCurrentItem(ch) {
			return (currentId !== -1 && ch.id === currentId) ||
				(currentId === -1 && currentSlug && String(ch.slug || '').toLowerCase() === currentSlug);
		}

		var itemsToShow = [];
		var startOffset = 0;

		if (kw !== '' || state.unreadOnly) {
			var isPureNum = kw !== '' && /^\d+(?:\.\d+)?$/.test(kw);
			var targetNum = isPureNum ? parseFloat(kw) : NaN;
			var exactMatches = [];
			var partialMatches = [];

			for (var i = 0; i < ordered.length; i++) {
				var ch = ordered[i];
				if (state.unreadOnly && !isCurrentItem(ch) && isChapterRead(ch)) {
					continue;
				}
				if (kw === '') {
					partialMatches.push(ch);
					continue;
				}
				var hay = (ch.name + ' ' + ch.ext).toLowerCase();
				if (isPureNum && ch.num === targetNum) {
					exactMatches.push(ch);
				} else if (hay.indexOf(kw) !== -1) {
					partialMatches.push(ch);
				}
			}
			itemsToShow = exactMatches.concat(partialMatches);
		} else {
			var totalChunks = Math.ceil(total / CHUNK_SIZE);
			if (state.activeChunk >= totalChunks) state.activeChunk = totalChunks - 1;
			if (state.activeChunk < 0) state.activeChunk = 0;

			startOffset = state.activeChunk * CHUNK_SIZE;
			itemsToShow = ordered.slice(startOffset, Math.min(total, startOffset + CHUNK_SIZE));
		}

		if (itemsToShow.length === 0) {
			var msg = state.unreadOnly && kw === ''
				? 'Semua chapter sudah Anda baca.'
				: 'Chapter "' + escapeHtml(state.query) + '" tidak ditemukan.';
			ui.listEl.innerHTML = '<div class="idn-toc-state">' + msg + '</div>';
			return;
		}

		var clipped = false;
		var renderLimit = (kw === '' && state.unreadOnly && itemsToShow.length > 250) ? 250 : itemsToShow.length;
		if (renderLimit < itemsToShow.length) clipped = true;

		var htmlParts = new Array(renderLimit);
		for (var k = 0; k < renderLimit; k++) {
			var item = itemsToShow[k];
			htmlParts[k] = buildCardHtml(item, isCurrentItem(item), startOffset + k + 1);
		}
		if (clipped) {
			htmlParts.push('<div class="idn-toc-state">Menampilkan 250 dari ' + itemsToShow.length.toLocaleString('id-ID') + ' bab belum dibaca. Gunakan kotak cari untuk bab tertentu.</div>');
		}

		ui.listEl.innerHTML = htmlParts.join('');

		if (shouldCenterCurrent && kw === '' && !state.unreadOnly) {
			scrollActiveIntoView(true);
		} else {
			ui.listEl.scrollTop = 0;
		}
	}

	function fetchChapters() {
		var cfg = resolveConfig();
		if (!cfg.mangaId) {
			state.loading = false;
			state.error = 'ID novel tidak terdeteksi di halaman ini.';
			renderAll(false);
			return;
		}

		state.loading = true;
		state.error = '';
		renderAll(false);

		var url = cfg.ajaxUrl + '?action=idn_reader_toc&manga_id=' + encodeURIComponent(cfg.mangaId);
		fetch(url, { credentials: 'same-origin' })
			.then(function (res) {
				if (!res.ok) throw new Error('HTTP ' + res.status);
				return res.json();
			})
			.then(function (json) {
				state.loading = false;
				if (!json || !json.success || !json.data) {
					state.error = (json && json.data && json.data.message) ? json.data.message : 'Gagal memuat daftar chapter.';
					renderAll(false);
					return;
				}
				state.chaptersAsc = Array.isArray(json.data.chapters) ? json.data.chapters : [];
				if (json.data.novelTitle) state.novelTitle = json.data.novelTitle;
				if (json.data.novelUrl) state.novelUrl = json.data.novelUrl;
				state.loaded = true;
				detectCurrentChapter();
				syncChunkToCurrent();
				renderAll(true);
			})
			.catch(function () {
				state.loading = false;
				state.error = 'Koneksi terganggu saat memuat daftar chapter.';
				renderAll(false);
			});
	}

	function ensureDrawerDOM() {
		if (state.initialized && ui.sheet && document.body.contains(ui.sheet)) {
			return true;
		}
		if (!document.body) return false;

		var cfg = resolveConfig();
		if (cfg.novelTitle) state.novelTitle = cfg.novelTitle;
		if (cfg.novelUrl) state.novelUrl = cfg.novelUrl;

		var sheet = document.getElementById('idn-toc-sheet');
		if (!sheet) {
			sheet = document.createElement('aside');
			sheet.id = 'idn-toc-sheet';
			sheet.className = 'idn-bottom-sheet idn-toc-sheet';
			sheet.setAttribute('aria-hidden', 'true');
			sheet.setAttribute('role', 'dialog');
			sheet.setAttribute('aria-label', 'Daftar Isi Novel');
			sheet.innerHTML =
				'<div class="idn-toc-top">' +
					'<div class="idn-toc-handle-bar"></div>' +
					'<div class="idn-toc-head-row">' +
						'<div class="idn-toc-brand">' +
							'<span class="idn-toc-eyebrow" id="idn-toc-eyebrow">Daftar Isi</span>' +
							'<h3 class="idn-toc-title" id="idn-toc-title">' + escapeHtml(state.novelTitle) + '</h3>' +
						'</div>' +
						'<div class="idn-toc-head-btns">' +
							'<a href="' + escapeHtml(state.novelUrl) + '" class="idn-toc-info-btn" id="idn-toc-info-link">Info</a>' +
							'<button type="button" data-toc-close class="idn-toc-close-btn" aria-label="Tutup">&times;</button>' +
						'</div>' +
					'</div>' +
					'<div class="idn-toc-progress-box">' +
						'<div class="idn-toc-progress-meta">' +
							'<span id="idn-toc-progress-left">Memuat daftar chapter...</span>' +
							'<span id="idn-toc-progress-pct"></span>' +
						'</div>' +
						'<div class="idn-toc-progress-track"><div class="idn-toc-progress-fill" id="idn-toc-progress-fill"></div></div>' +
					'</div>' +
				'</div>' +
				'<div class="idn-toc-controls">' +
					'<div class="idn-toc-search-wrap">' +
						'<span class="idn-toc-search-ico" aria-hidden="true">' +
							'<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>' +
						'</span>' +
						'<input type="text" id="idn-toc-search-input" class="idn-toc-search-input" placeholder="Ketik nomor bab atau kata judul..." autocomplete="off" inputmode="search">' +
						'<button type="button" id="idn-toc-search-clear" class="idn-toc-search-clear" aria-label="Bersihkan">&times;</button>' +
					'</div>' +
					'<div class="idn-toc-action-strip">' +
						'<div class="idn-toc-action-left">' +
							'<button type="button" id="idn-toc-unread-btn" class="idn-toc-chip-btn">Belum Dibaca</button>' +
						'</div>' +
						'<div class="idn-toc-action-right">' +
							'<button type="button" id="idn-toc-jump-btn" class="idn-toc-chip-btn" title="Lompat ke bab aktif">&#9678; Aktif</button>' +
							'<button type="button" id="idn-toc-sort-btn" class="idn-toc-chip-btn" title="Balik urutan"></button>' +
						'</div>' +
					'</div>' +
					'<div class="idn-toc-ranges is-hidden" id="idn-toc-ranges" role="tablist" aria-label="Rentang Chapter"></div>' +
				'</div>' +
				'<div class="idn-toc-list" id="idn-toc-list"></div>';

			document.body.appendChild(sheet);
		}

		ui.sheet       = sheet;
		ui.eyebrowEl   = document.getElementById('idn-toc-eyebrow');
		ui.titleEl     = document.getElementById('idn-toc-title');
		ui.infoLink    = document.getElementById('idn-toc-info-link');
		ui.progLeftEl  = document.getElementById('idn-toc-progress-left');
		ui.progPctEl   = document.getElementById('idn-toc-progress-pct');
		ui.progFillEl  = document.getElementById('idn-toc-progress-fill');
		ui.searchInput = document.getElementById('idn-toc-search-input');
		ui.searchClear = document.getElementById('idn-toc-search-clear');
		ui.unreadBtn   = document.getElementById('idn-toc-unread-btn');
		ui.jumpBtn     = document.getElementById('idn-toc-jump-btn');
		ui.sortBtn     = document.getElementById('idn-toc-sort-btn');
		ui.rangesWrap  = document.getElementById('idn-toc-ranges');
		ui.listEl      = document.getElementById('idn-toc-list');

		if (typeof MutationObserver !== 'undefined') {
			var classObs = new MutationObserver(function () {
				if (!ui.sheet.classList.contains('is-open')) {
					document.body.classList.remove('idn-toc-open');
				}
			});
			classObs.observe(ui.sheet, { attributes: true, attributeFilter: ['class'] });
		}

		ui.searchInput.addEventListener('input', function () {
			state.query = this.value;
			renderAll(false);
		});

		ui.searchClear.addEventListener('click', function () {
			ui.searchInput.value = '';
			state.query = '';
			syncChunkToCurrent();
			renderAll(true);
			ui.searchInput.focus();
		});

		ui.unreadBtn.addEventListener('click', function () {
			state.unreadOnly = !state.unreadOnly;
			renderAll(false);
		});

		ui.sortBtn.addEventListener('click', function () {
			state.order = state.order === 'asc' ? 'desc' : 'asc';
			try {
				localStorage.setItem(ORDER_STORAGE_KEY, state.order);
			} catch (e) {}
			syncChunkToCurrent();
			renderAll(true);
		});

		ui.jumpBtn.addEventListener('click', function () {
			state.query = '';
			ui.searchInput.value = '';
			state.unreadOnly = false;
			syncChunkToCurrent();
			renderAll(true);
		});

		ui.rangesWrap.addEventListener('click', function (e) {
			var pill = e.target.closest('.idn-toc-range-pill');
			if (!pill) return;
			var idx = parseInt(pill.dataset.chunk, 10);
			if (!isNaN(idx) && idx !== state.activeChunk) {
				state.activeChunk = idx;
				renderAll(false);
			}
		});

		ui.listEl.addEventListener('click', function (e) {
			if (e.target.closest('#idn-toc-retry-btn')) {
				fetchChapters();
			}
		});

		state.initialized = true;
		return true;
	}

	function openTocSheet() {
		if (!ensureDrawerDOM()) return;

		var backdrop = document.getElementById('idn-sheet-backdrop');
		var bottomBar = document.getElementById('idn-bottom-bar');
		var chapBtn = document.getElementById('idn-chap-toggle');

		closeEverySheet();
		loadReadHistory();

		ui.sheet.classList.add('is-open');
		ui.sheet.setAttribute('aria-hidden', 'false');
		document.body.classList.add('idn-toc-open');
		if (backdrop) backdrop.classList.add('is-open');
		if (bottomBar) bottomBar.classList.remove('is-hidden');
		if (chapBtn) chapBtn.classList.add('is-active');

		if (!state.loaded && !state.loading) {
			fetchChapters();
		} else if (state.loaded) {
			renderAll(true);
		}
	}

	// Pasang pencegat klik sejak awal agar tidak pernah kalah cepat dari listener lama di functions.php
	document.addEventListener('click', function (e) {
		var target = e.target;
		if (!target || !target.closest) return;

		var chapBtn = target.closest('#idn-chap-toggle');
		if (chapBtn) {
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();

			if (ui.sheet && ui.sheet.classList.contains('is-open')) {
				closeEverySheet();
			} else {
				openTocSheet();
			}
			return;
		}

		if (target.closest('[data-toc-close]') || target.id === 'idn-sheet-backdrop') {
			if (ui.sheet && ui.sheet.classList.contains('is-open')) {
				closeEverySheet();
			}
			return;
		}

		var otherBarBtn = target.closest('#idn-bottom-bar .idn-bar-btn');
		if (otherBarBtn && otherBarBtn.id !== 'idn-chap-toggle' && ui.sheet && ui.sheet.classList.contains('is-open')) {
			ui.sheet.classList.remove('is-open');
			ui.sheet.setAttribute('aria-hidden', 'true');
			document.body.classList.remove('idn-toc-open');
			var btnDaftar = document.getElementById('idn-chap-toggle');
			if (btnDaftar) btnDaftar.classList.remove('is-active');
		}
	}, true);

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && ui.sheet && ui.sheet.classList.contains('is-open')) {
			closeEverySheet();
		}
	});

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			if (document.querySelector('.reading-content')) {
				ensureDrawerDOM();
			}
		});
	} else if (document.querySelector('.reading-content')) {
		ensureDrawerDOM();
	}
})();