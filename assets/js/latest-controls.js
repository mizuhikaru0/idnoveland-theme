(function() {
	'use strict';

	document.addEventListener('DOMContentLoaded', function() {
		const headings = Array.from(document.querySelectorAll('h2, h3, .idn-sec-title, .idn-section-title'));
		const latestHeading = headings.find(h => (h.textContent || '').trim().toLowerCase().includes('rilis terbaru'));
		if (!latestHeading) return;

		const section = latestHeading.closest('section, .idn-section') || latestHeading.parentElement.parentElement;
		if (!section || section.dataset.idnLatestControlsInit === '1') return;

		const grid = section.querySelector('.idn-novel-grid');
		if (!grid) return;

		const headBar = latestHeading.parentElement;
		if (!headBar) return;

		section.dataset.idnLatestControlsInit = '1';
		headBar.classList.add('idn-latest-head');
		grid.classList.add('idn-latest-grid');

		const originalCards = Array.from(grid.querySelectorAll(':scope > .idn-card'));
		if (!originalCards.length) return;

		// Rapikan struktur judul tanpa menghapus .idn-card__badge agar deteksi END pada pil chapter tetap aktif
		originalCards.forEach(card => {
			const bodyEl = card.querySelector('.idn-card__body');
			const titleEl = card.querySelector('.idn-card__title');
			if (!bodyEl || !titleEl) return;

			const titleParent = titleEl.parentElement;
			if (titleParent && titleParent !== bodyEl && titleParent.parentElement === bodyEl) {
				titleParent.classList.add('idn-list-title-row');
			} else {
				const titleRow = document.createElement('div');
				titleRow.className = 'idn-list-title-row';
				bodyEl.insertBefore(titleRow, titleEl);
				titleRow.appendChild(titleEl);
			}
		});

		// Bangun tombol Acak + 3 pilihan gaya: 1. List+Cover (Default), 2. Grid, 3. List Ringkas
		const toolsWrap = document.createElement('div');
		toolsWrap.className = 'idn-latest-tools';
		toolsWrap.innerHTML = `
			<div class="idn-latest-shuffle-group">
				<button type="button" class="idn-latest-action-btn" id="idn-latest-shuffle-btn" title="Acak urutan daftar update" aria-label="Acak urutan daftar update">
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>
				</button>
				<button type="button" class="idn-latest-action-btn idn-latest-reset-btn" id="idn-latest-reset-btn" title="Kembalikan urutan terbaru" aria-label="Kembalikan urutan terbaru" hidden>
					<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
				</button>
			</div>

			<div class="idn-latest-view-group" role="group" aria-label="Pilihan gaya tampilan Rilis Terbaru">
				<button type="button" class="idn-latest-view-btn" data-view="list-thumb" title="List Simple dengan Cover" aria-label="List Simple dengan Cover" aria-pressed="true">
					<svg width="13.5" height="13.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="6" height="7" rx="1"/><line x1="12" y1="6" x2="21" y2="6"/><line x1="12" y1="10" x2="18" y2="10"/><rect x="3" y="14" width="6" height="7" rx="1"/><line x1="12" y1="16" x2="21" y2="16"/><line x1="12" y1="20" x2="18" y2="20"/></svg>
				</button>
				<button type="button" class="idn-latest-view-btn" data-view="grid" title="Tampilan Grid" aria-label="Tampilan Grid" aria-pressed="false">
					<svg width="13.5" height="13.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.2"/><rect x="14" y="3" width="7" height="7" rx="1.2"/><rect x="3" y="14" width="7" height="7" rx="1.2"/><rect x="14" y="14" width="7" height="7" rx="1.2"/></svg>
				</button>
				<button type="button" class="idn-latest-view-btn" data-view="list-text" title="List Ringkas Tanpa Cover" aria-label="List Ringkas Tanpa Cover" aria-pressed="false">
					<svg width="13.5" height="13.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
				</button>
			</div>
		`;

		const moreLink = headBar.querySelector(':scope > a');
		const rightGroup = document.createElement('div');
		rightGroup.className = 'idn-latest-head-right';
		rightGroup.appendChild(toolsWrap);
		if (moreLink) {
			rightGroup.appendChild(moreLink);
		}
		headBar.appendChild(rightGroup);

		const VIEW_KEY = 'idn_home_latest_view_v2';
		const viewBtns = Array.from(toolsWrap.querySelectorAll('.idn-latest-view-btn'));
		const shuffleBtn = document.getElementById('idn-latest-shuffle-btn');
		const resetBtn = document.getElementById('idn-latest-reset-btn');

		let currentView = 'list-thumb';
		try {
			const saved = localStorage.getItem(VIEW_KEY);
			if (saved === 'list-thumb' || saved === 'grid' || saved === 'list-text') {
				currentView = saved;
			}
		} catch (e) {}

		function applyView(mode, animate) {
			currentView = mode;
			try {
				localStorage.setItem(VIEW_KEY, mode);
				document.documentElement.setAttribute('data-idn-latest-view', mode);
			} catch (e) {}

			const updateDom = () => {
				grid.classList.remove('is-view-list-thumb', 'is-view-grid', 'is-view-list-text');
				grid.classList.add('is-view-' + mode);
				viewBtns.forEach(btn => {
					const active = btn.dataset.view === mode;
					btn.classList.toggle('is-active', active);
					btn.setAttribute('aria-pressed', String(active));
				});
			};

			if (animate) {
				grid.classList.add('is-switching');
				setTimeout(() => {
					updateDom();
					grid.classList.remove('is-switching');
				}, 110);
			} else {
				updateDom();
			}
		}

		viewBtns.forEach(btn => {
			btn.addEventListener('click', function() {
				const target = btn.dataset.view || 'list-thumb';
				if (target === currentView) return;
				applyView(target, true);
			});
		});

		if (shuffleBtn) {
			shuffleBtn.addEventListener('click', function() {
				const cards = Array.from(grid.querySelectorAll(':scope > .idn-card'));
				if (cards.length < 2) return;

				shuffleBtn.classList.remove('is-spinning');
				void shuffleBtn.offsetWidth;
				shuffleBtn.classList.add('is-spinning', 'is-active');
				if (resetBtn) resetBtn.hidden = false;

				grid.classList.add('is-switching');
				setTimeout(() => {
					const beforeFirst = cards[0];
					for (let i = cards.length - 1; i > 0; i--) {
						const j = Math.floor(Math.random() * (i + 1));
						const tmp = cards[i];
						cards[i] = cards[j];
						cards[j] = tmp;
					}
					if (cards[0] === beforeFirst && cards.length > 1) {
						const swap = cards[0];
						cards[0] = cards[1];
						cards[1] = swap;
					}

					const frag = document.createDocumentFragment();
					cards.forEach(c => frag.appendChild(c));
					grid.appendChild(frag);
					grid.classList.remove('is-switching');
				}, 120);
			});
		}

		if (resetBtn) {
			resetBtn.addEventListener('click', function() {
				grid.classList.add('is-switching');
				setTimeout(() => {
					const frag = document.createDocumentFragment();
					originalCards.forEach(c => frag.appendChild(c));
					grid.appendChild(frag);
					if (shuffleBtn) shuffleBtn.classList.remove('is-active');
					resetBtn.hidden = true;
					grid.classList.remove('is-switching');
				}, 120);
			});
		}

		applyView(currentView, false);
	});
})();
