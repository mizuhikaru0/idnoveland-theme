(function() {
	'use strict';

	document.addEventListener('DOMContentLoaded', function() {
		// Jangan aktif di halaman baca chapter
		if (document.querySelector('.reading-content')) return;

		const root = document.getElementById('idn-smart-related');
		const dataEl = document.getElementById('idn-smart-related-data');
		if (!root || !dataEl) return;

		let payload = { items: [], hasCompleted: false };
		try {
			payload = JSON.parse(dataEl.textContent || '{}');
		} catch (e) {
			return;
		}

		const allItems = Array.isArray(payload.items) ? payload.items : [];
		if (!allItems.length) return;

		// Pindahkan tepat menggantikan posisi .related-manga bawaan Madara
		const oldRelated = document.querySelector('.related-manga');
		if (oldRelated && oldRelated.parentNode) {
			oldRelated.parentNode.insertBefore(root, oldRelated);
			oldRelated.remove();
		} else {
			const targetWrap = document.querySelector('.c-page__content, .main-col-inner');
			if (targetWrap) targetWrap.appendChild(root);
		}
		root.hidden = false;

		const listEl = document.getElementById('idn-srel-list');
		const footEl = document.getElementById('idn-srel-foot');
		const loadMoreBtn = document.getElementById('idn-srel-loadmore');
		const shuffleBtn = document.getElementById('idn-srel-shuffle');
		const viewToggleBtn = document.getElementById('idn-srel-view-toggle');
		const tabBtns = Array.from(root.querySelectorAll('.idn-srel__tab'));
		const modalEl = document.getElementById('idn-srel-modal');
		const modalBodyEl = document.getElementById('idn-srel-modal-body');

		const VIEW_KEY = 'idn_srel_view_mode_v1';
		let activeTab = 'similar';
		let isCarousel = false;
		let visibleCount = 4;
		let currentPool = [];

		try {
			isCarousel = localStorage.getItem(VIEW_KEY) === 'carousel';
		} catch (e) {}

		// Deteksi novel yang pernah dibaca pengguna dari localStorage Idnoveland
		function getReadSlugsSet() {
			const set = new Set();
			try {
				const prog = JSON.parse(localStorage.getItem('idn_novel_progress_v1') || '{}');
				if (prog && typeof prog === 'object') {
					Object.keys(prog).forEach(k => {
						set.add(String(k));
						const entry = prog[k];
						if (entry && entry.url) {
							const seg = String(entry.url).split('?')[0].replace(/\/+$/, '').split('/').pop();
							if (seg) set.add(seg);
						}
					});
				}
			} catch (e) {}
			return set;
		}
		const readSet = getReadSlugsSet();

		function escHtml(str) {
			return String(str || '')
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;')
				.replace(/'/g, '&#39;');
		}

		function buildPoolForTab(tabName) {
			const copy = allItems.slice();
			if (tabName === 'rating') {
				copy.sort((a, b) => (b.rating - a.rating) || (b.reviewCount - a.reviewCount) || (b.simScore - a.simScore));
			} else if (tabName === 'popular') {
				copy.sort((a, b) => (b.views - a.views) || (b.simScore - a.simScore));
			} else if (tabName === 'marathon') {
				if (payload.hasCompleted) {
					const completed = copy.filter(it => it.statusKey === 'completed');
					const others = copy.filter(it => it.statusKey !== 'completed').sort((a, b) => b.chapters - a.chapters);
					completed.sort((a, b) => (b.simScore - a.simScore) || (b.chapters - a.chapters));
					return completed.concat(others);
				}
				copy.sort((a, b) => (b.chapters - a.chapters) || (b.simScore - a.simScore));
			} else {
				copy.sort((a, b) => (b.simScore - a.simScore) || (b.views - a.views));
			}
			return copy;
		}

		function applyViewModeUI() {
			listEl.classList.toggle('is-carousel', isCarousel);
			if (viewToggleBtn) {
				viewToggleBtn.classList.toggle('is-active', isCarousel);
				viewToggleBtn.innerHTML = isCarousel
					? '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>'
					: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>';
			}
		}

		function renderCards() {
			const limit = isCarousel ? Math.min(currentPool.length, 10) : Math.min(currentPool.length, visibleCount);
			const slice = currentPool.slice(0, limit);

			listEl.innerHTML = slice.map(item => {
				const stClass = item.statusKey === 'completed' ? 'is-completed' : (item.statusKey === 'hiatus' ? 'is-hiatus' : '');
				const topGenres = (item.genres || []).slice(0, 2);
				const isRead = readSet.has(String(item.id)) || readSet.has(String(item.slug));

				let matchText = '';
				if (item.sameAuthor) {
					matchText = 'Penulis sama';
				} else if (item.sharedGenres > 0) {
					matchText = item.sharedGenres + ' genre sama';
				} else if (item.matchPct > 0) {
					matchText = 'Cocok ' + item.matchPct + '%';
				} else {
					matchText = item.views > 0 ? item.views.toLocaleString('id-ID') + ' views' : 'Rekomendasi';
				}

				const chLabel = item.chapters > 0 ? item.chapters + ' Ch.' : 'Baru';

				return `
				<article class="idn-srel-card">
					<div class="idn-srel-card__media">
						<a href="${escHtml(item.url)}" class="idn-srel-card__cover-link">
							${item.cover ? `<img src="${escHtml(item.cover)}" alt="${escHtml(item.title)}" loading="lazy" decoding="async">` : ''}
						</a>
						<span class="idn-srel-badge ${stClass}">${escHtml(item.status)}</span>
						${item.rating > 0 ? `<span class="idn-srel-score"><span class="idn-star" aria-hidden="true">★</span>${item.rating.toFixed(1)}</span>` : ''}
						<div class="idn-srel-card__bar">
							<span class="idn-srel-ch">${escHtml(chLabel)}</span>
							<button type="button" class="idn-srel-peek-btn" data-peek-id="${item.id}" aria-label="Intip ${escHtml(item.title)}">
								<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
								<span>Intip</span>
							</button>
						</div>
					</div>

					<div class="idn-srel-card__body">
						<h3 class="idn-srel-card__title">
							<a href="${escHtml(item.url)}" title="${escHtml(item.title)}">${escHtml(item.title)}</a>
						</h3>

						${topGenres.length ? `
						<div class="idn-srel-card__genres">
							${topGenres.map(g => `<span class="idn-srel-gchip ${g.match ? 'is-match' : ''}">${escHtml(g.name)}</span>`).join('')}
						</div>` : ''}

						<div class="idn-srel-card__meta">
							<span class="idn-srel-match-txt">${escHtml(matchText)}</span>
							${isRead ? '<span class="idn-srel-read-tag">Dibaca</span>' : ''}
						</div>
					</div>
				</article>`;
			}).join('');

			if (footEl && loadMoreBtn) {
				if (!isCarousel && currentPool.length > visibleCount) {
					const remaining = currentPool.length - visibleCount;
					loadMoreBtn.textContent = 'Tampilkan Lainnya (+' + Math.min(4, remaining) + ')';
					footEl.hidden = false;
				} else {
					footEl.hidden = true;
				}
			}
		}

		function openQuickPreview(novelId) {
			const item = allItems.find(it => Number(it.id) === Number(novelId));
			if (!item || !modalEl || !modalBodyEl) return;

			const hasFirstCh = Boolean(item.firstChUrl);
			const ratingPill = item.rating > 0
				? `<span class="idn-srel-pv-pill is-star">★ ${item.rating.toFixed(1)} (${item.reviewCount} ulasan)</span>`
				: '';

			modalBodyEl.innerHTML = `
				<div class="idn-srel-pv-top">
					<div class="idn-srel-pv-cover">
						${item.cover ? `<img src="${escHtml(item.cover)}" alt="${escHtml(item.title)}">` : ''}
					</div>
					<div class="idn-srel-pv-info">
						<h3 id="idn-srel-modal-title" class="idn-srel-pv-title">${escHtml(item.title)}</h3>
						<div class="idn-srel-pv-stats">
							<span class="idn-srel-pv-pill">${escHtml(item.status)}</span>
							<span class="idn-srel-pv-pill">${item.chapters > 0 ? item.chapters + ' Chapter' : 'Baru Rilis'}</span>
							${ratingPill}
							${item.matchPct > 0 ? `<span class="idn-srel-pv-pill">Cocok ${item.matchPct}%</span>` : ''}
						</div>
						${item.author ? `<div class="idn-srel-pv-author">Penulis: <strong>${escHtml(item.author)}</strong></div>` : ''}
					</div>
				</div>

				${(item.genres || []).length ? `
				<div class="idn-srel-pv-genres">
					${item.genres.map(g => `<span class="idn-srel-gchip ${g.match ? 'is-match' : ''}">${escHtml(g.name)}</span>`).join('')}
				</div>` : ''}

				<p class="idn-srel-pv-syn">${escHtml(item.synopsis)}</p>

				<div class="idn-srel-pv-actions ${hasFirstCh ? '' : 'is-single'}">
					${hasFirstCh ? `<a href="${escHtml(item.firstChUrl)}" class="idn-srel-pv-btn idn-srel-pv-btn--primary">Mulai Baca</a>` : ''}
					<a href="${escHtml(item.url)}" class="idn-srel-pv-btn ${hasFirstCh ? 'idn-srel-pv-btn--secondary' : 'idn-srel-pv-btn--primary'}">Buka Halaman Novel</a>
				</div>
			`;

			modalEl.hidden = false;
			document.body.style.overflow = 'hidden';
		}

		function closeQuickPreview() {
			if (!modalEl) return;
			modalEl.hidden = true;
			document.body.style.overflow = '';
		}

		// Event: Tab Kurasi
		tabBtns.forEach(btn => {
			btn.addEventListener('click', function() {
				activeTab = btn.dataset.tab || 'similar';
				visibleCount = 4;
				tabBtns.forEach(b => {
					const active = b === btn;
					b.classList.toggle('is-active', active);
					b.setAttribute('aria-selected', String(active));
				});
				currentPool = buildPoolForTab(activeTab);
				renderCards();
			});
		});

		// Event: Acak Ulang (Shuffle)
		if (shuffleBtn) {
			shuffleBtn.addEventListener('click', function() {
				listEl.classList.add('is-fading');
				for (let i = currentPool.length - 1; i > 0; i--) {
					const j = Math.floor(Math.random() * (i + 1));
					const tmp = currentPool[i];
					currentPool[i] = currentPool[j];
					currentPool[j] = tmp;
				}
				setTimeout(() => {
					renderCards();
					listEl.classList.remove('is-fading');
				}, 130);
			});
		}

		// Event: Toggle Grid vs Geser Samping
		if (viewToggleBtn) {
			viewToggleBtn.addEventListener('click', function() {
				isCarousel = !isCarousel;
				try {
					localStorage.setItem(VIEW_KEY, isCarousel ? 'carousel' : 'grid');
				} catch (e) {}
				applyViewModeUI();
				renderCards();
			});
		}

		// Event: Tampilkan Lainnya
		if (loadMoreBtn) {
			loadMoreBtn.addEventListener('click', function() {
				visibleCount += 4;
				renderCards();
			});
		}

		// Event: Intip Cepat (Quick Preview)
		listEl.addEventListener('click', function(e) {
			const peekBtn = e.target.closest('[data-peek-id]');
			if (!peekBtn) return;
			e.preventDefault();
			e.stopPropagation();
			openQuickPreview(peekBtn.dataset.peekId);
		});

		if (modalEl) {
			modalEl.addEventListener('click', function(e) {
				if (e.target.closest('[data-close-srel-modal]')) {
					closeQuickPreview();
				}
			});
		}

		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape' && modalEl && !modalEl.hidden) {
				closeQuickPreview();
			}
		});

		// Inisialisasi awal
		currentPool = buildPoolForTab(activeTab);
		applyViewModeUI();
		renderCards();
	});
})();