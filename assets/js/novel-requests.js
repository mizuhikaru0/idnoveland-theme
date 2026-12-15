(function () {
	'use strict';

	const cfg = window.IDN_REQ_CFG || {};
	if (!cfg.ajaxUrl) return;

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

	function triggerAuthModal(type) {
		if (type === 'register') {
			const regTrigger = document.querySelector('[data-open-idn-signup="1"], #idn-header-register-btn');
			if (regTrigger) {
				regTrigger.click();
				return;
			}
		}
		const loginTrigger = document.querySelector('#idn-header-login-btn, [data-target="#form-login"], a[href="#form-login"]');
		if (loginTrigger) {
			loginTrigger.click();
			return;
		}
		if (cfg.loginUrl) {
			window.location.href = cfg.loginUrl;
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		const root = document.getElementById('idn-req-app');
		if (!root) return;

		const state = {
			status: 'all',
			origin: 'all',
			sort: 'votes',
			q: '',
			page: 1,
			hasMore: false,
			items: [],
			counts: { all: 0, pending: 0, reviewing: 0, approved: 0, translating: 0, completed: 0, rejected: 0, totalVotes: 0 },
			pickedGenres: []
		};

		let searchTimer = null;
		let dupTimer = null;

		const statusDefs = cfg.statuses || {};
		const originDefs = cfg.origins || {};
		const genreDefs = cfg.genres || [];

		function renderShell() {
			const statusTabs = [
				{ key: 'all', label: 'Semua (' + state.counts.all + ')' },
				{ key: 'pending', label: '⏳ Menunggu (' + state.counts.pending + ')' },
				{ key: 'approved', label: '✅ Diterima (' + state.counts.approved + ')' },
				{ key: 'translating', label: '🚀 Diterjemahkan (' + state.counts.translating + ')' },
				{ key: 'completed', label: '🎉 Rilis (' + state.counts.completed + ')' },
				{ key: 'rejected', label: '❌ Ditolak (' + state.counts.rejected + ')' }
			];

			const originOptions = Object.keys(originDefs)
				.map(function (k) {
					return '<option value="' + escHtml(k) + '"' + (state.origin === k ? ' selected' : '') + '>' + escHtml(originDefs[k].label) + '</option>';
				})
				.join('');

			const activeProjects = (state.counts.translating || 0) + (state.counts.completed || 0);

			root.innerHTML =
				'<section class="idn-req-hero">' +
					'<div>' +
						'<span class="idn-req-eyebrow">Komunitas Idnoveland</span>' +
						'<h1>Papan Request Novel</h1>' +
						'<p>Punya web novel atau light novel favorit yang ingin diterjemahkan? Ajukan judulnya di sini atau tekan <strong>▲ Dukung</strong> pada request pembaca lain agar segera diprioritaskan!</p>' +
					'</div>' +
					'<div class="idn-req-hero__right">' +
						'<div class="idn-req-stats">' +
							'<div class="idn-req-stat"><strong>' + state.counts.all + '</strong><span>Request</span></div>' +
							'<div class="idn-req-stat"><strong>' + activeProjects + '</strong><span>Digarap</span></div>' +
							'<div class="idn-req-stat"><strong>' + state.counts.totalVotes + '</strong><span>Dukungan</span></div>' +
						'</div>' +
						'<div class="idn-req-cta-row">' +
							'<button type="button" id="idn-open-req-modal" class="idn-req-new-btn">＋ Ajukan Request Novel</button>' +
							(cfg.isAdmin ? '<a href="' + escHtml(cfg.adminManageUrl) + '" class="idn-req-admin-link">Kelola Admin</a>' : '') +
						'</div>' +
					'</div>' +
				'</section>' +

				'<div class="idn-req-toolbar">' +
					'<div class="idn-req-tabs">' +
						statusTabs.map(function (t) {
							return '<button type="button" class="idn-req-tab ' + (state.status === t.key ? 'is-active' : '') + '" data-req-st="' + t.key + '">' + escHtml(t.label) + '</button>';
						}).join('') +
					'</div>' +
					'<div class="idn-req-controls">' +
						'<div class="idn-req-search-box">' +
							'<span class="idn-req-search-ico">🔍</span>' +
							'<input type="search" id="idn-req-search" value="' + escHtml(state.q) + '" placeholder="Cari judul novel, genre, atau kata kunci...">' +
						'</div>' +
						'<select id="idn-req-origin-filter" class="idn-req-select" aria-label="Filter bahasa">' +
							'<option value="all">Semua Bahasa</option>' +
							originOptions +
						'</select>' +
						'<select id="idn-req-sort" class="idn-req-select" aria-label="Urutkan">' +
							'<option value="votes"' + (state.sort === 'votes' ? ' selected' : '') + '>Terbanyak Didukung</option>' +
							'<option value="newest"' + (state.sort === 'newest' ? ' selected' : '') + '>Terbaru</option>' +
							'<option value="oldest"' + (state.sort === 'oldest' ? ' selected' : '') + '>Terlama</option>' +
						'</select>' +
					'</div>' +
				'</div>' +

				'<div id="idn-req-list" class="idn-req-list"></div>' +
				'<div id="idn-req-load-wrap" class="idn-req-load-wrap" style="display:none;">' +
					'<button type="button" id="idn-req-load-more" class="idn-req-load-btn">Muat Request Lainnya</button>' +
				'</div>' +
				renderModalHtml();

			bindEvents();
			renderList();
		}

		function renderModalHtml() {
			const canSubmit = cfg.isLoggedIn || cfg.allowGuest;
			const originOpts = Object.keys(originDefs)
				.map(function (k) {
					return '<option value="' + escHtml(k) + '">' + escHtml(originDefs[k].label) + '</option>';
				})
				.join('');

			const genreBtns = genreDefs
				.map(function (g) {
					return '<button type="button" class="idn-genre-opt" data-pick-genre="' + escHtml(g) + '">' + escHtml(g) + '</button>';
				})
				.join('');

			if (!canSubmit) {
				return (
					'<div id="idn-req-modal" class="idn-req-modal" aria-hidden="true">' +
						'<div class="idn-req-backdrop" data-close-req="1"></div>' +
						'<div class="idn-req-dialog" role="dialog" aria-modal="true">' +
							'<div class="idn-req-modal-head">' +
								'<h2>Masuk untuk Mengajukan Request</h2>' +
								'<button type="button" class="idn-req-close" data-close-req="1">✕</button>' +
							'</div>' +
							'<p style="margin:0 0 16px;font-size:13.5px;line-height:1.55;color:var(--r-muted);">Fitur pengajuan judul novel baru dikhususkan bagi pembaca yang sudah masuk agar antrean request tetap rapi dan bebas spam. Anda tetap bisa menekan <strong>▲ Dukung</strong> pada judul yang sudah ada tanpa login.</p>' +
							'<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
								'<button type="button" class="idn-req-submit-btn" style="flex:1;" id="idn-req-go-register">Daftar Akun Gratis</button>' +
								'<button type="button" class="idn-req-load-btn" style="flex:1;height:44px;border-radius:12px;" id="idn-req-go-login">Masuk</button>' +
							'</div>' +
						'</div>' +
					'</div>'
				);
			}

			return (
				'<div id="idn-req-modal" class="idn-req-modal" aria-hidden="true">' +
					'<div class="idn-req-backdrop" data-close-req="1"></div>' +
					'<div class="idn-req-dialog" role="dialog" aria-modal="true" aria-label="Ajukan Request Novel">' +
						'<div class="idn-req-modal-head">' +
							'<h2>Ajukan Request Novel</h2>' +
							'<button type="button" class="idn-req-close" data-close-req="1">✕</button>' +
						'</div>' +
						'<div id="idn-req-form-msg" class="idn-req-msg" hidden></div>' +
						'<form id="idn-req-form" novalidate>' +
							'<input type="text" name="hp_check" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;width:0;height:0;">' +
							(!cfg.isLoggedIn
								? '<div class="idn-req-field"><label>Nama Tampilan Anda *</label><input type="text" name="guest_name" maxlength="40" required placeholder="Nama Anda..."></div>'
								: '') +
							'<div class="idn-req-field">' +
								'<label>Judul Novel *</label>' +
								'<input type="text" name="title" id="idn-req-title-input" maxlength="140" required placeholder="Contoh: The Legendary Hero is an Academy Honors Student">' +
							'</div>' +
							'<div id="idn-dup-box" class="idn-dup-box" hidden></div>' +
							'<div class="idn-req-row-2">' +
								'<div class="idn-req-field">' +
									'<label>Judul Alternatif / Raw (opsional)</label>' +
									'<input type="text" name="alt_title" maxlength="140" placeholder="Judul Jepang / Korea / China">' +
								'</div>' +
								'<div class="idn-req-field">' +
									'<label>Bahasa Asal *</label>' +
									'<select name="origin">' + originOpts + '</select>' +
								'</div>' +
							'</div>' +
							'<div class="idn-req-field">' +
								'<label>Tautan Sumber / Raw / NovelUpdates (opsional)</label>' +
								'<input type="url" name="source_url" placeholder="https://ncode.syosetu.com/... atau https://novelupdates.com/...">' +
							'</div>' +
							'<div class="idn-req-field">' +
								'<label>Pilih Genre (maks. 5)</label>' +
								'<div class="idn-genre-picker" id="idn-genre-picker">' + genreBtns + '</div>' +
							'</div>' +
							'<div class="idn-req-field">' +
								'<label>Sinopsis Singkat / Alasan Wajib Diterjemahkan *</label>' +
								'<textarea name="reason" rows="3" maxlength="1200" required placeholder="Ceritakan sedikit premisnya atau kenapa novel ini seru banget untuk diterjemahkan..."></textarea>' +
							'</div>' +
							'<button type="submit" id="idn-req-submit-btn" class="idn-req-submit-btn">Kirim Request Novel</button>' +
						'</form>' +
					'</div>' +
				'</div>'
			);
		}

		function renderCard(item) {
			const stObj = statusDefs[item.status] || { label: item.status, icon: '•' };
			const origObj = originDefs[item.origin] || { label: item.origin.toUpperCase(), short: item.origin.toUpperCase() };

			const genresHtml = (item.genres || []).length
				? '<div class="idn-req-genres">' +
					item.genres.map(function (g) {
						return '<span class="idn-req-genre-pill">' + escHtml(g) + '</span>';
					}).join('') +
				  '</div>'
				: '';

			const adminNoteHtml = item.adminNote
				? '<div class="idn-req-admin-box"><strong>Catatan Penerjemah / Admin:</strong>' + escHtml(item.adminNote) + '</div>'
				: '';

			const readBtnHtml = item.novelUrl
				? '<a href="' + escHtml(item.novelUrl) + '" class="idn-req-read-link">📖 Baca di Idnoveland &rarr;</a>'
				: '';

			const srcHtml = item.sourceUrl
				? '<a href="' + escHtml(item.sourceUrl) + '" target="_blank" rel="noopener noreferrer" class="idn-req-src-link">🔗 Sumber / Raw</a>'
				: '';

			const delHtml = item.canDelete
				? '<button type="button" class="idn-req-del-btn" data-del-req="' + item.id + '">Hapus</button>'
				: '';

			return (
				'<article class="idn-req-card" data-req-id="' + item.id + '">' +
					'<div class="idn-req-vote-col">' +
						'<button type="button" class="idn-vote-btn ' + (item.myVote ? 'is-voted' : '') + '" data-vote-req="' + item.id + '" title="Dukung request ini">' +
							'<span class="idn-vote-btn__arrow">▲</span>' +
							'<span class="idn-vote-btn__num">' + item.votes + '</span>' +
							'<span class="idn-vote-btn__lbl">' + (item.myVote ? 'Didukung' : 'Dukung') + '</span>' +
						'</button>' +
					'</div>' +
					'<div class="idn-req-body">' +
						'<div class="idn-req-card-top">' +
							'<span class="idn-req-status st-' + escHtml(item.status) + '">' + escHtml(stObj.icon + ' ' + stObj.label) + '</span>' +
							'<span class="idn-req-origin">' + escHtml(origObj.label) + '</span>' +
						'</div>' +
						'<h3 class="idn-req-title">' + escHtml(item.title) + '</h3>' +
						(item.altTitle ? '<div class="idn-req-alt">' + escHtml(item.altTitle) + '</div>' : '') +
						genresHtml +
						'<p class="idn-req-reason">' + escHtml(item.reason) + '</p>' +
						adminNoteHtml +
						readBtnHtml +
						'<div class="idn-req-foot">' +
							'<div class="idn-req-author">' +
								'<img src="' + escHtml(item.avatar) + '" alt="" loading="lazy">' +
								'<strong>' + escHtml(item.author) + '</strong>' +
								(item.badge ? '<span class="idn-req-badge">' + escHtml(item.badge.label) + '</span>' : '') +
								'<span>• ' + escHtml(item.timeAgo) + '</span>' +
							'</div>' +
							'<div class="idn-req-foot-actions">' +
								srcHtml +
								delHtml +
							'</div>' +
						'</div>' +
					'</div>' +
				'</article>'
			);
		}

		function renderList() {
			const listEl = document.getElementById('idn-req-list');
			const loadWrap = document.getElementById('idn-req-load-wrap');
			if (!listEl) return;

			if (!state.items.length) {
				listEl.innerHTML =
					'<div class="idn-req-empty">' +
						(state.q ? 'Tidak ditemukan request novel untuk "<strong>' + escHtml(state.q) + '</strong>".' : 'Belum ada request novel di kategori ini. Jadilah yang pertama mengajukan!') +
					'</div>';
			} else {
				listEl.innerHTML = state.items.map(renderCard).join('');
			}

			if (loadWrap) {
				loadWrap.style.display = state.hasMore ? 'block' : 'none';
			}

			listEl.querySelectorAll('[data-vote-req]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const rid = parseInt(btn.dataset.voteReq, 10);
					handleVote(rid);
				});
			});

			listEl.querySelectorAll('[data-del-req]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const rid = parseInt(btn.dataset.delReq, 10);
					if (!confirm('Hapus request novel ini?')) return;
					apiPost('idn_req_delete', { req_id: rid }).then(function (res) {
						if (res.success) loadRequests(false);
						else alert((res.data && res.data.message) || 'Gagal menghapus request.');
					});
				});
			});
		}

		function handleVote(reqId) {
			apiPost('idn_req_vote', { req_id: reqId }).then(function (res) {
				if (!res.success) return;
				const target = state.items.find(function (x) { return x.id === reqId; });
				if (target) {
					const diff = res.data.votes - target.votes;
					target.votes = res.data.votes;
					target.myVote = res.data.myVote;
					state.counts.totalVotes = Math.max(0, (state.counts.totalVotes || 0) + diff);
					renderList();
				}
			});
		}

		function openModal() {
			const modal = document.getElementById('idn-req-modal');
			if (!modal) return;
			modal.classList.add('is-open');
			modal.setAttribute('aria-hidden', 'false');
			document.body.style.overflow = 'hidden';
			const inp = document.getElementById('idn-req-title-input');
			if (inp) setTimeout(function () { inp.focus(); }, 40);
		}

		function closeModal() {
			const modal = document.getElementById('idn-req-modal');
			if (!modal) return;
			modal.classList.remove('is-open');
			modal.setAttribute('aria-hidden', 'true');
			document.body.style.overflow = '';
		}

		function bindEvents() {
			const openBtn = document.getElementById('idn-open-req-modal');
			if (openBtn) openBtn.addEventListener('click', openModal);

			root.querySelectorAll('[data-close-req="1"]').forEach(function (el) {
				el.addEventListener('click', closeModal);
			});

			const goReg = document.getElementById('idn-req-go-register');
			const goLog = document.getElementById('idn-req-go-login');
			if (goReg) goReg.addEventListener('click', function () { closeModal(); triggerAuthModal('register'); });
			if (goLog) goLog.addEventListener('click', function () { closeModal(); triggerAuthModal('login'); });

			root.querySelectorAll('[data-req-st]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					state.status = btn.dataset.reqSt;
					state.page = 1;
					loadRequests(false);
				});
			});

			const searchInp = document.getElementById('idn-req-search');
			if (searchInp) {
				searchInp.addEventListener('input', function () {
					clearTimeout(searchTimer);
					searchTimer = setTimeout(function () {
						state.q = searchInp.value.trim();
						state.page = 1;
						loadRequests(false);
					}, 280);
				});
			}

			const origSel = document.getElementById('idn-req-origin-filter');
			if (origSel) {
				origSel.addEventListener('change', function () {
					state.origin = origSel.value;
					state.page = 1;
					loadRequests(false);
				});
			}

			const sortSel = document.getElementById('idn-req-sort');
			if (sortSel) {
				sortSel.addEventListener('change', function () {
					state.sort = sortSel.value;
					state.page = 1;
					loadRequests(false);
				});
			}

			const loadMoreBtn = document.getElementById('idn-req-load-more');
			if (loadMoreBtn) {
				loadMoreBtn.addEventListener('click', function () {
					state.page += 1;
					loadRequests(true);
				});
			}

			// Multi-pilih Genre di Modal
			state.pickedGenres = [];
			root.querySelectorAll('[data-pick-genre]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const g = btn.dataset.pickGenre;
					const idx = state.pickedGenres.indexOf(g);
					if (idx !== -1) {
						state.pickedGenres.splice(idx, 1);
						btn.classList.remove('is-picked');
					} else {
						if (state.pickedGenres.length >= 5) return;
						state.pickedGenres.push(g);
						btn.classList.add('is-picked');
					}
				});
			});

			// Deteksi Duplikat Pintar saat mengetik judul
			const titleInp = document.getElementById('idn-req-title-input');
			const dupBox = document.getElementById('idn-dup-box');
			if (titleInp && dupBox) {
				titleInp.addEventListener('input', function () {
					const val = titleInp.value.trim();
					clearTimeout(dupTimer);
					if (val.length < 3) {
						dupBox.hidden = true;
						dupBox.innerHTML = '';
						return;
					}
					dupTimer = setTimeout(function () {
						apiPost('idn_req_check_dup', { q: val }).then(function (res) {
							if (!res.success) return;
							const novels = (res.data && res.data.novels) || [];
							const reqs = (res.data && res.data.requests) || [];
							if (!novels.length && !reqs.length) {
								dupBox.hidden = true;
								return;
							}
							let html = '<div class="idn-dup-box__title">⚡ Ditemukan judul serupa:</div>';
							novels.forEach(function (n) {
								html += '<div class="idn-dup-item"><span>📚 <strong>Sudah ada di Idnoveland:</strong> ' + escHtml(n.title) + '</span><a href="' + escHtml(n.url) + '">Baca &rarr;</a></div>';
							});
							reqs.forEach(function (r) {
								html += '<div class="idn-dup-item"><span>📝 <strong>Sudah di-request:</strong> ' + escHtml(r.title) + ' (▲ ' + r.votes + ')</span><button type="button" data-quick-vote="' + r.id + '">▲ Dukung</button></div>';
							});
							dupBox.innerHTML = html;
							dupBox.hidden = false;

							dupBox.querySelectorAll('[data-quick-vote]').forEach(function (qb) {
								qb.addEventListener('click', function () {
									const rid = parseInt(qb.dataset.quickVote, 10);
									handleVote(rid);
									closeModal();
								});
							});
						});
					}, 360);
				});
			}

			// Submit Form Request
			const form = document.getElementById('idn-req-form');
			const msgBox = document.getElementById('idn-req-form-msg');
			const submitBtn = document.getElementById('idn-req-submit-btn');
			if (form) {
				form.addEventListener('submit', function (e) {
					e.preventDefault();
					msgBox.hidden = true;
					submitBtn.disabled = true;
					submitBtn.textContent = 'Mengirim...';

					apiPost('idn_req_submit', {
						hp_check: form.hp_check ? form.hp_check.value : '',
						guest_name: form.guest_name ? form.guest_name.value.trim() : '',
						title: form.title.value.trim(),
						alt_title: form.alt_title.value.trim(),
						origin: form.origin.value,
						source_url: form.source_url.value.trim(),
						genres: JSON.stringify(state.pickedGenres),
						reason: form.reason.value.trim()
					})
						.then(function (res) {
							msgBox.hidden = false;
							if (!res.success) {
								msgBox.className = 'idn-req-msg is-error';
								msgBox.textContent = (res.data && res.data.message) || 'Gagal mengirim request.';
								submitBtn.disabled = false;
								submitBtn.textContent = 'Kirim Request Novel';
								return;
							}
							msgBox.className = 'idn-req-msg is-success';
							msgBox.textContent = res.data.message;
							form.reset();
							state.pickedGenres = [];
							setTimeout(function () {
								closeModal();
								state.status = 'all';
								state.sort = 'newest';
								state.page = 1;
								loadRequests(false);
							}, 900);
						})
						.catch(function () {
							msgBox.hidden = false;
							msgBox.className = 'idn-req-msg is-error';
							msgBox.textContent = 'Koneksi bermasalah. Silakan coba lagi.';
							submitBtn.disabled = false;
							submitBtn.textContent = 'Kirim Request Novel';
						});
				});
			}
		}

		function loadRequests(append) {
			apiPost('idn_req_fetch', {
				status: state.status,
				origin: state.origin,
				sort: state.sort,
				q: state.q,
				page: state.page
			}).then(function (res) {
				if (!res.success) return;
				const d = res.data;
				state.items = append ? state.items.concat(d.items || []) : (d.items || []);
				state.hasMore = Boolean(d.hasMore);
				state.counts = d.counts || state.counts;
				renderShell();
			});
		}

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') closeModal();
		});

		renderShell();
		loadRequests(false);
	});
})();