(function () {
	'use strict';

	const cfg = window.IDN_ANN_CFG || {};
	if (!cfg.ajaxUrl) return;

	const SEEN_KEY = 'idn_ann_seen_ids_v1';
	const DISMISS_BANNER_KEY = 'idn_ann_dismissed_banner_v1';
	let liveRecentIds = Array.isArray(cfg.recentIds) ? cfg.recentIds.map(Number) : [];

	function getVisitorToken() {
		try {
			let tok = localStorage.getItem('idn_forum_vtoken');
			if (!tok) {
				tok = 'idn_' + Math.random().toString(36).slice(2) + Date.now().toString(36);
				localStorage.setItem('idn_forum_vtoken', tok);
			}
			return tok;
		} catch (e) {
			return '';
		}
	}

	function getSeenIds() {
		try {
			const arr = JSON.parse(localStorage.getItem(SEEN_KEY) || '[]');
			return Array.isArray(arr) ? arr.map(Number) : [];
		} catch (e) {
			return [];
		}
	}

	function markIdsSeen(ids) {
		try {
			const merged = Array.from(new Set(getSeenIds().concat((ids || []).map(Number)))).slice(-80);
			localStorage.setItem(SEEN_KEY, JSON.stringify(merged));
		} catch (e) {}
		updateBellBadge();
	}

	function countUnread() {
		const seen = getSeenIds();
		return liveRecentIds.filter(function (id) { return seen.indexOf(id) === -1; }).length;
	}

	function updateBellBadge() {
		const badge = document.getElementById('idn-ann-bell-badge');
		if (!badge) return;
		const unread = countUnread();
		if (unread > 0) {
			badge.textContent = unread > 9 ? '9+' : String(unread);
			badge.hidden = false;
			badge.style.display = 'inline-flex';
		} else {
			badge.hidden = true;
			badge.style.display = 'none';
		}
	}

	function escHtml(s) {
		return String(s || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function apiPost(action, data) {
		const params = new URLSearchParams();
		params.append('action', action);
		params.append('visitor_token', getVisitorToken());
		Object.keys(data || {}).forEach(function (k) {
			if (data[k] !== undefined && data[k] !== null) {
				params.append(k, data[k]);
			}
		});
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: params.toString()
		}).then(function (r) {
			return r.json();
		});
	}

	function renderTopBanner(bannerData) {
		const isReader = Boolean(document.querySelector('.reading-content'));
		if (isReader || !bannerData || !bannerData.id) return;

		let dismissedId = 0;
		try { dismissedId = Number(localStorage.getItem(DISMISS_BANNER_KEY) || '0'); } catch (e) {}
		if (dismissedId === Number(bannerData.id) || document.getElementById('idn-ann-topbar')) return;

		const bar = document.createElement('div');
		bar.id = 'idn-ann-topbar';
		bar.className = 'idn-ann-topbar';
		bar.innerHTML =
			'<div class="idn-ann-topbar__inner">' +
				'<div class="idn-ann-topbar__main">' +
					'<span class="idn-ann-topbar__pill">' + escHtml(bannerData.catIcon + ' ' + bannerData.catLabel) + '</span>' +
					'<a class="idn-ann-topbar__title" href="' + escHtml(bannerData.shareUrl) + '">' + escHtml(bannerData.title) + '</a>' +
				'</div>' +
				'<div class="idn-ann-topbar__right">' +
					(bannerData.ctaUrl
						? '<a class="idn-ann-topbar__cta" href="' + escHtml(bannerData.ctaUrl) + '">' + escHtml(bannerData.ctaLabel || 'Lihat') + ' &rarr;</a>'
						: '<a class="idn-ann-topbar__cta" href="' + escHtml(bannerData.shareUrl) + '">Detail &rarr;</a>') +
					'<button type="button" class="idn-ann-topbar__close" id="idn-ann-topbar-close" aria-label="Tutup spanduk">✕</button>' +
				'</div>' +
			'</div>';

const appHeader = document.getElementById('idn-app-header');
 	if (appHeader && appHeader.parentNode) {
 		appHeader.parentNode.insertBefore(bar, appHeader.nextSibling);
 	} else {
 		document.body.prepend(bar);
 	}

		document.getElementById('idn-ann-topbar-close').addEventListener('click', function () {
			try { localStorage.setItem(DISMISS_BANNER_KEY, String(bannerData.id)); } catch (e) {}
			bar.remove();
		});
	}

	/* ======================================================================
	   A. SUNTIK LONCENG HEADER, LACI "KABAR TERBARU" & SPANDUK KILAT
	   ====================================================================== */
	function initGlobalChrome() {
		const headerRight = document.querySelector('#idn-app-header .idn-app-header__right');
		const themeBtn = document.getElementById('idn-theme-toggle-btn');

		// 1. Tombol Lonceng Notifikasi di Header (HP & PC)
		if (headerRight && !document.getElementById('idn-ann-bell-btn')) {
			const bellBtn = document.createElement('button');
			bellBtn.type = 'button';
			bellBtn.id = 'idn-ann-bell-btn';
			bellBtn.className = 'idn-icon-btn idn-ann-bell-btn';
			bellBtn.title = 'Pengumuman & Pembaruan Web';
			bellBtn.setAttribute('aria-label', 'Pengumuman & Pembaruan');
			bellBtn.innerHTML =
				'<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
					'<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>' +
					'<path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>' +
				'</svg>' +
				'<span id="idn-ann-bell-badge" class="idn-ann-bell-badge" hidden></span>';

			if (themeBtn && themeBtn.parentNode === headerRight) {
				headerRight.insertBefore(bellBtn, themeBtn);
			} else {
				headerRight.appendChild(bellBtn);
			}

			bellBtn.addEventListener('click', openDrawer);
			updateBellBadge();
		}

		// 2. Spanduk Kilat awal dari data halaman
		if (cfg.banner) {
			renderTopBanner(cfg.banner);
		}

		// 3. Sinkronisasi Real-Time via AJAX agar tetap akurat meski halaman terkena LiteSpeed Cache
		apiPost('idn_ann_ping', {}).then(function (res) {
			if (!res || !res.success || !res.data) return;
			if (Array.isArray(res.data.recentIds)) {
				liveRecentIds = res.data.recentIds.map(Number);
				updateBellBadge();
			}
			if (res.data.banner) {
				renderTopBanner(res.data.banner);
			}
		}).catch(function () {});

		// 4. Laci Samping "Kabar & Pembaruan Terbaru"
		if (!document.getElementById('idn-ann-drawer-wrap')) {
			const wrap = document.createElement('div');
			wrap.id = 'idn-ann-drawer-wrap';
			wrap.className = 'idn-ann-drawer-wrap';
			wrap.setAttribute('aria-hidden', 'true');
			wrap.innerHTML =
				'<div class="idn-ann-backdrop" data-close-drawer="1"></div>' +
				'<aside class="idn-ann-drawer" role="dialog" aria-modal="true" aria-label="Pengumuman Terbaru">' +
					'<div class="idn-ann-drawer__head">' +
						'<h3>🔔 Pengumuman &amp; Pembaruan</h3>' +
						'<div style="display:flex;align-items:center;gap:6px;">' +
							'<button type="button" id="idn-ann-mark-read" class="idn-ann-mark-read-btn" title="Tandai semua sudah dibaca">✓ Tandai dibaca</button>' +
							'<button type="button" class="idn-ann-drawer__close" data-close-drawer="1" aria-label="Tutup">✕</button>' +
						'</div>' +
					'</div>' +
					'<div id="idn-ann-drawer-body" class="idn-ann-drawer__body">' +
						'<div class="idn-ann-skeleton">Memuat kabar terbaru...</div>' +
					'</div>' +
					'<div class="idn-ann-drawer__foot">' +
						(cfg.isAdmin ? '<a href="' + escHtml(cfg.adminUrl) + '" class="idn-ann-mini-link">＋ Kelola Admin</a>' : '<span></span>') +
						'<a href="' + escHtml(cfg.pageUrl) + '" class="idn-ann-cta-btn" style="padding:7px 14px;font-size:12.5px;">Lihat Semua Pengumuman &rarr;</a>' +
					'</div>' +
				'</aside>';

			document.body.appendChild(wrap);
			wrap.querySelectorAll('[data-close-drawer="1"]').forEach(function (el) {
				el.addEventListener('click', closeDrawer);
			});

			const markReadBtn = document.getElementById('idn-ann-mark-read');
			if (markReadBtn) {
				markReadBtn.addEventListener('click', function () {
					markIdsSeen(liveRecentIds);
					document.querySelectorAll('#idn-ann-drawer-body .idn-ann-mini-card.is-unread').forEach(function (c) {
						c.classList.remove('is-unread');
					});
					markReadBtn.textContent = '✓ Sudah dibaca';
				});
			}
		}
	}

	let drawerLoaded = false;

	function openDrawer() {
		const wrap = document.getElementById('idn-ann-drawer-wrap');
		if (!wrap) return;
		wrap.classList.add('is-open');
		wrap.setAttribute('aria-hidden', 'false');
		document.body.style.overflow = 'hidden';

		const markReadBtn = document.getElementById('idn-ann-mark-read');
		if (markReadBtn) {
			markReadBtn.hidden = countUnread() === 0;
			markReadBtn.textContent = '✓ Tandai dibaca';
		}

		if (!drawerLoaded) {
			apiPost('idn_ann_fetch', { category: 'all', page: 1, per_page: 8 }).then(function (res) {
				drawerLoaded = true;
				const body = document.getElementById('idn-ann-drawer-body');
				if (!body) return;
				const items = (res && res.success && res.data && res.data.items) || [];
				if (!items.length) {
					body.innerHTML = '<div class="idn-ann-empty">Belum ada pengumuman saat ini.</div>';
					return;
				}

				// Sinkronkan juga daftar ID terbaru dari hasil fetch laci
				liveRecentIds = Array.from(new Set(liveRecentIds.concat(items.map(function (it) { return Number(it.id); }))));
				updateBellBadge();
				if (markReadBtn) markReadBtn.hidden = countUnread() === 0;

				const seenList = getSeenIds();
				const cats = cfg.categories || {};
				body.innerHTML = items.map(function (it) {
					const c = cats[it.category] || { icon: '📢', label: 'Info' };
					const isUnread = seenList.indexOf(Number(it.id)) === -1;
					return (
						'<article class="idn-ann-mini-card ' + (isUnread ? 'is-unread' : '') + '" data-mini-id="' + it.id + '">' +
							'<div class="idn-ann-badges">' +
								'<span class="idn-ann-cat cat-' + escHtml(it.category) + '">' + escHtml(c.icon + ' ' + c.label) + '</span>' +
								(it.version ? '<span class="idn-ann-ver">' + escHtml(it.version) + '</span>' : '') +
								(it.pinned ? '<span class="idn-ann-pin-tag">📌 Pin</span>' : '') +
								'<span style="margin-left:auto;font-size:11px;color:var(--a-muted);">' + escHtml(it.timeAgo) + '</span>' +
							'</div>' +
							'<h4>' + escHtml(it.title) + '</h4>' +
							'<p>' + escHtml(it.excerpt) + '</p>' +
							'<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">' +
								'<a class="idn-ann-mini-link" data-read-ann="' + it.id + '" href="' + escHtml(it.shareUrl) + '">Baca selengkapnya &rarr;</a>' +
								(it.ctaUrl ? '<a class="idn-ann-mini-link" data-read-ann="' + it.id + '" href="' + escHtml(it.ctaUrl) + '">' + escHtml(it.ctaLabel || 'Buka') + '</a>' : '') +
							'</div>' +
						'</article>'
					);
				}).join('');

				body.querySelectorAll('[data-read-ann]').forEach(function (link) {
					link.addEventListener('click', function () {
						markIdsSeen([Number(link.dataset.readAnn)]);
					});
				});
			});
		}
	}

	function closeDrawer() {
		const wrap = document.getElementById('idn-ann-drawer-wrap');
		if (!wrap) return;
		wrap.classList.remove('is-open');
		wrap.setAttribute('aria-hidden', 'true');
		document.body.style.overflow = '';
	}

	/* ======================================================================
	   B. HALAMAN PUSAT PENGUMUMAN & CHANGELOG (/pengumuman/)
	   ====================================================================== */
	function initBoardPage() {
		const board = document.getElementById('idn-ann-board');
		if (!board) return;

		const cats = cfg.categories || {};
		const reactDefs = cfg.reactions || {};
		const params = new URLSearchParams(window.location.search);
		const focusId = parseInt(params.get('lihat') || '0', 10) || 0;

		const state = {
			category: 'all',
			q: '',
			page: 1,
			hasMore: false,
			items: [],
			counts: { all: 0, feature: 0, news: 0, novel: 0, event: 0, maintenance: 0 }
		};

		let searchTimer = null;

		function recordViewOnce(annId) {
			try {
				const k = 'idn_ann_v_' + annId;
				if (sessionStorage.getItem(k)) return;
				sessionStorage.setItem(k, '1');
			} catch (e) {}
			apiPost('idn_ann_view', { ann_id: annId });
		}

		function renderShell() {
			const tabItems = [{ key: 'all', label: 'Semua (' + (state.counts.all || 0) + ')' }];
			Object.keys(cats).forEach(function (k) {
				tabItems.push({
					key: k,
					label: cats[k].icon + ' ' + cats[k].label + ' (' + (state.counts[k] || 0) + ')'
				});
			});

			board.innerHTML =
				'<section class="idn-ann-hero">' +
					'<div>' +
						'<span class="idn-ann-eyebrow">Pembaruan &amp; Kabar Resmi</span>' +
						'<h1>Pengumuman Idnoveland</h1>' +
						'<p>Ikuti penambahan fitur web terbaru, perbaikan sistem, jadwal rilis novel, serta informasi penting lainnya dari tim Idnoveland.</p>' +
					'</div>' +
					(cfg.isAdmin ? '<a href="' + escHtml(cfg.adminUrl) + '" class="idn-ann-admin-btn">＋ Buat Pengumuman</a>' : '') +
				'</section>' +
				'<div class="idn-ann-toolbar">' +
					'<div class="idn-ann-tabs">' +
						tabItems.map(function (t) {
							return '<button type="button" class="idn-ann-tab ' + (state.category === t.key ? 'is-active' : '') + '" data-ann-cat="' + t.key + '">' + escHtml(t.label) + '</button>';
						}).join('') +
					'</div>' +
					'<input type="search" id="idn-ann-search" class="idn-ann-search" value="' + escHtml(state.q) + '" placeholder="🔍 Cari pengumuman, fitur baru, atau versi...">' +
				'</div>' +
				'<div id="idn-ann-list" class="idn-ann-list"></div>' +
				'<div id="idn-ann-load-wrap" class="idn-ann-load-wrap" style="display:none;">' +
					'<button type="button" id="idn-ann-load-more" class="idn-ann-load-btn">Muat Pengumuman Lainnya</button>' +
				'</div>';

			board.querySelectorAll('[data-ann-cat]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					state.category = btn.dataset.annCat;
					state.page = 1;
					loadBoard(false);
				});
			});

			const sInp = document.getElementById('idn-ann-search');
			if (sInp) {
				sInp.addEventListener('input', function () {
					clearTimeout(searchTimer);
					searchTimer = setTimeout(function () {
						state.q = sInp.value.trim();
						state.page = 1;
						loadBoard(false);
					}, 260);
				});
			}

			const moreBtn = document.getElementById('idn-ann-load-more');
			if (moreBtn) {
				moreBtn.addEventListener('click', function () {
					state.page += 1;
					loadBoard(true);
				});
			}

			renderList();
		}

		function renderCard(item) {
			const c = cats[item.category] || { icon: '📢', label: 'Info' };
			const isFocus = focusId > 0 && Number(item.id) === focusId;

			const reactsHtml = Object.keys(reactDefs)
				.map(function (rk) {
					const cnt = (item.reactions && item.reactions[rk]) || 0;
					const active = (item.myReacts || []).indexOf(rk) !== -1;
					return (
						'<button type="button" class="idn-ann-react-btn ' + (active ? 'is-active' : '') + '" data-ann-react="' + rk + '" title="' + escHtml(reactDefs[rk].label) + '">' +
							reactDefs[rk].icon + ' <span>' + cnt + '</span>' +
						'</button>'
					);
				})
				.join('');

			return (
				'<article id="pengumuman-' + item.id + '" class="idn-ann-card ' + (item.pinned ? 'is-pinned' : '') + (isFocus ? ' is-highlight' : '') + '" data-ann-id="' + item.id + '">' +
					(item.image ? '<img class="idn-ann-card__banner" src="' + escHtml(item.image) + '" alt="' + escHtml(item.title) + '" loading="lazy">' : '') +
					'<div class="idn-ann-card__inner">' +
						'<div class="idn-ann-badges">' +
							'<span class="idn-ann-cat cat-' + escHtml(item.category) + '">' + escHtml(c.icon + ' ' + c.label) + '</span>' +
							(item.version ? '<span class="idn-ann-ver">' + escHtml(item.version) + '</span>' : '') +
							(item.pinned ? '<span class="idn-ann-pin-tag">📌 Disematkan</span>' : '') +
						'</div>' +
						'<h2 class="idn-ann-title">' + escHtml(item.title) + '</h2>' +
						'<div class="idn-ann-meta">' +
							'<img src="' + escHtml(item.avatar) + '" alt="" loading="lazy">' +
							'<strong>' + escHtml(item.author) + '</strong>' +
							'<span>• ' + escHtml(item.dateFull) + '</span>' +
							'<span>• 👁️ ' + item.views + ' dilihat</span>' +
						'</div>' +
						'<div class="idn-ann-content">' + item.html + '</div>' +
						(item.ctaUrl
							? '<div class="idn-ann-cta-wrap"><a href="' + escHtml(item.ctaUrl) + '" class="idn-ann-cta-btn">' + escHtml(item.ctaLabel || 'Lihat Detail') + ' &rarr;</a></div>'
							: '') +
						'<div class="idn-ann-foot">' +
							'<div class="idn-ann-reacts">' + reactsHtml + '</div>' +
							'<button type="button" class="idn-ann-share-btn" data-ann-share="' + escHtml(item.shareUrl) + '">🔗 Bagikan</button>' +
						'</div>' +
					'</div>' +
				'</article>'
			);
		}

		let scrolledToFocus = false;

		function renderList() {
			const listEl = document.getElementById('idn-ann-list');
			const moreWrap = document.getElementById('idn-ann-load-wrap');
			if (!listEl) return;

			if (!state.items.length) {
				listEl.innerHTML = '<div class="idn-ann-empty">Belum ada pengumuman pada kategori ini.</div>';
			} else {
				listEl.innerHTML = state.items.map(renderCard).join('');
				state.items.forEach(function (it) { recordViewOnce(it.id); });
				markIdsSeen(state.items.map(function (it) { return Number(it.id); }));
			}

			if (moreWrap) {
				moreWrap.style.display = state.hasMore ? 'block' : 'none';
			}

			listEl.querySelectorAll('[data-ann-react]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const card = btn.closest('.idn-ann-card');
					const aid = parseInt(card.dataset.annId, 10);
					const rkey = btn.dataset.annReact;
					apiPost('idn_ann_react', { ann_id: aid, react_key: rkey }).then(function (res) {
						if (!res.success) return;
						const target = state.items.find(function (x) { return Number(x.id) === aid; });
						if (target) {
							target.reactions = res.data.reactions;
							target.myReacts = res.data.myReacts;
							renderList();
						}
					});
				});
			});

			listEl.querySelectorAll('[data-ann-share]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const url = btn.dataset.annShare;
					if (navigator.clipboard && navigator.clipboard.writeText) {
						navigator.clipboard.writeText(url).then(function () {
							btn.textContent = '✓ Tautan Disalin';
							setTimeout(function () { btn.textContent = '🔗 Bagikan'; }, 1800);
						});
					} else {
						prompt('Salin tautan pengumuman ini:', url);
					}
				});
			});

			if (focusId > 0 && !scrolledToFocus) {
				const targetEl = document.getElementById('pengumuman-' + focusId);
				if (targetEl) {
					scrolledToFocus = true;
					setTimeout(function () {
						targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
					}, 120);
				}
			}
		}

		function loadBoard(append) {
			apiPost('idn_ann_fetch', {
				category: state.category,
				q: state.q,
				page: state.page,
				per_page: 10
			}).then(function (res) {
				if (!res.success) return;
				const d = res.data;
				state.items = append ? state.items.concat(d.items || []) : (d.items || []);
				state.hasMore = Boolean(d.hasMore);
				state.counts = d.counts || state.counts;
				renderShell();
			});
		}

		renderShell();
		loadBoard(false);
	}

	document.addEventListener('DOMContentLoaded', function () {
		initGlobalChrome();
		initBoardPage();
	});

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') closeDrawer();
	});
})();

/* ==========================================================================
   FIX POSISI SPANDUK KILAT (#idn-ann-topbar) AGAR SELALU DI BAWAH HEADER ATAS
   ========================================================================== */
(function () {
	'use strict';

	function pinTopbarUnderHeader() {
		const bar = document.getElementById('idn-ann-topbar');
		const appHeader = document.getElementById('idn-app-header');
		if (!bar || !appHeader || !document.body) return;

		if (appHeader.parentNode !== document.body || document.body.firstElementChild !== appHeader) {
			document.body.prepend(appHeader);
		}

		if (appHeader.nextSibling !== bar) {
			appHeader.parentNode.insertBefore(bar, appHeader.nextSibling);
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		pinTopbarUnderHeader();
		requestAnimationFrame(pinTopbarUnderHeader);
		setTimeout(pinTopbarUnderHeader, 150);
	});

	window.addEventListener('load', pinTopbarUnderHeader);
})();