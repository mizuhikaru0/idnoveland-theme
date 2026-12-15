(function () {
	'use strict';

	const cfg = window.IDN_FORUM_CFG || {};
	if (!cfg.ajaxUrl) return;

	const EMOJI_MAP = {
		fire: { icon: '🔥', label: 'Seru' },
		laugh: { icon: '😂', label: 'Ngakak' },
		shock: { icon: '😱', label: 'Plot Twist' },
		sad: { icon: '😭', label: 'Sedih' },
		clap: { icon: '👏', label: 'Keren' }
	};

	const QUICK_EMOJIS = ['🔥', '😂', '😱', '😭', '❤️', '👏', '🤔', '😤', '✨', '👍'];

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

	function escHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function clientPreviewFormat(raw) {
		let text = escHtml(raw);
		text = text.replace(/\[img\](.*?)\[\/img\]/gis, function (_, url) {
			const clean = url.trim();
			if (!/^https?:\/\//i.test(clean)) return '';
			return '<figure class="idn-cmt-media"><img src="' + escHtml(clean) + '" alt="Pratinjau gambar" /></figure>';
		});
		text = text.replace(/\[quote=([^\]]+)\](.*?)\[\/quote\]/gis, '<blockquote class="idn-cmt-quote"><cite>$1</cite><div>$2</div></blockquote>');
		text = text.replace(/\[quote\](.*?)\[\/quote\]/gis, '<blockquote class="idn-cmt-quote"><div>$1</div></blockquote>');
		text = text.replace(/\[spoiler\](.*?)\[\/spoiler\]/gis, '<span class="idn-cmt-spoiler is-revealed"><span class="idn-cmt-spoiler__tag">Spoiler</span><span class="idn-cmt-spoiler__body">$1</span></span>');
		text = text.replace(/\[b\](.*?)\[\/b\]/gis, '<strong>$1</strong>');
		text = text.replace(/\[i\](.*?)\[\/i\]/gis, '<em>$1</em>');
		text = text.replace(/(^|\s)(@[A-Za-z0-9_.\-]{2,32})/g, '$1<span class="idn-cmt-mention">$2</span>');
		return text.replace(/\n/g, '<br>');
	}

	function openAuthModal(type) {
		const targetSel = type === 'register' ? '#form-sign-up' : '#form-login';
		const trigger = document.querySelector('[data-target="' + targetSel + '"], a[href*="' + targetSel + '"]');
		if (trigger) {
			trigger.click();
			return;
		}
		if (window.jQuery && window.jQuery(targetSel).length && typeof window.jQuery(targetSel).modal === 'function') {
			window.jQuery(targetSel).modal('show');
			return;
		}
		window.location.href = type === 'register' && cfg.registerUrl ? cfg.registerUrl : cfg.loginUrl;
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

	document.addEventListener('DOMContentLoaded', function () {
		const isChapterPage = Boolean(document.querySelector('.reading-content') || cfg.isChapter);
		let root = document.getElementById('idn-forum-root');

		if (isChapterPage) {
			// Pindahkan (atau buat baru) forum tepat di bawah navigasi chapter bawah agar tidak ikut tersembunyi di .sidebar-col
			const oldDiscussion = root
				? root.closest('#manga-discussion, .manga-discussion, .comments-area')
				: document.querySelector('#manga-discussion, .manga-discussion, .comments-area');

			if (!root) {
				root = document.createElement('div');
				root.id = 'idn-forum-root';
				root.className = 'idn-forum-wrap';
			}

			let slot = document.getElementById('idn-chapter-forum-slot');
			if (!slot) {
				slot = document.createElement('section');
				slot.id = 'idn-chapter-forum-slot';
				slot.className = 'idn-chapter-forum-slot';
				const navFoot = document.getElementById('manga-reading-nav-foot');
				const readWrap = document.querySelector('.read-container') || document.querySelector('.reading-content');
				if (navFoot && navFoot.parentNode) {
					navFoot.parentNode.insertBefore(slot, navFoot.nextSibling);
				} else if (readWrap && readWrap.parentNode) {
					readWrap.parentNode.insertBefore(slot, readWrap.nextSibling);
				} else {
					document.body.appendChild(slot);
				}
			}

			slot.appendChild(root);

			// Sembunyikan sisa wadah diskusi bawaan Madara agar tidak ada kotak kosong ganda
			if (oldDiscussion && oldDiscussion !== slot && !oldDiscussion.contains(slot)) {
				oldDiscussion.style.setProperty('display', 'none', 'important');
			}
		} else if (!root) {
			const fallbackTarget = document.querySelector('#manga-discussion, .manga-discussion, .comments-area');
			if (!fallbackTarget) return;
			fallbackTarget.innerHTML = '<div id="idn-forum-root" class="idn-forum-wrap"></div>';
			root = document.getElementById('idn-forum-root');
		}

		const navHead = document.getElementById('manga-reading-nav-head');
		const navChapterSlug = navHead ? (navHead.dataset.chapter || '') : '';
		const navPostId = navHead ? parseInt(navHead.dataset.id || '0', 10) : 0;

		let activeChapterSlug = root.dataset.chapterSlug || cfg.chapterSlug || navChapterSlug || '';
		let activeChapterTitle = root.dataset.chapterTitle || cfg.chapterTitle || '';
		let activeChapterUrl = root.dataset.chapterUrl || cfg.chapterUrl || window.location.href;

		if (isChapterPage && !activeChapterSlug) {
			const parts = window.location.pathname.replace(/\/+$/, '').split('/').filter(Boolean);
			if (parts.length > 0) {
				activeChapterSlug = parts[parts.length - 1];
			}
		}

		if (isChapterPage && !activeChapterTitle) {
			const selOpt = document.querySelector('select.single-chapter-select option:checked');
			const hEl = document.querySelector('h1#chapter-heading, .chapter-heading');
			activeChapterTitle = (selOpt && selOpt.textContent.trim()) || (hEl && hEl.textContent.trim()) || activeChapterSlug;
		}

		const state = {
			postId: parseInt(root.dataset.postId || cfg.postId || navPostId, 10) || 0,
			scope: isChapterPage ? 'chapter' : 'all',
			filterChapter: '',
			sort: 'newest',
			page: 1,
			hasMore: false,
			items: [],
			chapters: [],
			counts: { all: 0, chapter: 0, general: 0 },
			guestStatus: cfg.guestStatus || { allowed: true, used: 0, limit: 1, waitText: '' },
			replyTo: null,
			previewMode: false
		};

		// Lightbox global untuk gambar/GIF komentar
		const lightbox = document.createElement('div');
		lightbox.className = 'idn-img-lightbox';
		lightbox.innerHTML = '<img src="" alt="Tampilan penuh" />';
		lightbox.addEventListener('click', function () {
			lightbox.classList.remove('is-open');
		});
		document.body.appendChild(lightbox);

		function renderShell() {
			const tabHtml = isChapterPage
				? '<button type="button" class="idn-forum-tab ' + (state.scope === 'chapter' ? 'is-active' : '') + '" data-scope="chapter">📖 Diskusi Bab Ini (' + state.counts.chapter + ')</button>' +
				  '<button type="button" class="idn-forum-tab ' + (state.scope === 'all' ? 'is-active' : '') + '" data-scope="all">💬 Semua Komentar Novel (' + state.counts.all + ')</button>'
				: '<button type="button" class="idn-forum-tab ' + (state.scope === 'all' ? 'is-active' : '') + '" data-scope="all">Semua Diskusi (' + state.counts.all + ')</button>' +
				  '<button type="button" class="idn-forum-tab ' + (state.scope === 'general' ? 'is-active' : '') + '" data-scope="general">Komentar Umum (' + state.counts.general + ')</button>';

			let chapterFilterHtml = '';
			if (!isChapterPage && state.chapters.length > 0) {
				chapterFilterHtml = '<select class="idn-forum-select" id="idn-chap-filter" aria-label="Filter per chapter">' +
					'<option value="">Filter per Bab...</option>' +
					state.chapters.map(function (ch) {
						const sel = state.scope === 'specific_chapter' && state.filterChapter === ch.slug ? ' selected' : '';
						return '<option value="' + escHtml(ch.slug) + '"' + sel + '>' + escHtml(ch.title) + ' (' + ch.count + ')</option>';
					}).join('') +
					'</select>';
			}

			let guestBannerHtml = '';
			if (!cfg.isLoggedIn) {
				const exhausted = !state.guestStatus.allowed;
				const msg = exhausted
					? '<strong>Batas Komentar Tamu Terpakai (1/1 hari ini):</strong> Anda dapat mengirim komentar tamu lagi dalam <strong>' + escHtml(state.guestStatus.waitText) + '</strong>. Daftarkan akun gratis untuk berkomentar bebas tanpa batas!'
					: '<strong>Mode Tamu (Kuota 1 Komentar / Hari):</strong> Anda dapat mengirim 1 komentar setiap 24 jam. <strong>Daftar akun gratis</strong> untuk berkomentar bebas tanpa batas, naik level lencana, dan mengedit komentar!';
				guestBannerHtml =
					'<div class="idn-guest-notice ' + (exhausted ? 'is-exhausted' : '') + '">' +
						'<div class="idn-guest-notice__text">' + msg + '</div>' +
						'<div class="idn-guest-notice__actions">' +
							'<button type="button" class="idn-guest-cta-btn" data-auth="register">Daftar Akun</button>' +
							'<button type="button" class="idn-guest-cta-btn is-outline" data-auth="login">Masuk</button>' +
						'</div>' +
					'</div>';
			}

			const guestFieldsHtml = !cfg.isLoggedIn
				? '<div class="idn-guest-fields">' +
					'<input type="text" id="idn-guest-name" class="idn-input" maxlength="40" placeholder="Nama tampilan Anda (wajib)..." />' +
					'<input type="email" id="idn-guest-email" class="idn-input" placeholder="Email (opsional, untuk avatar Gravatar)..." />' +
				  '</div>'
				: '';

			const quoteSceneBtn = isChapterPage
				? '<button type="button" class="idn-tool-btn" data-tool="scene" title="Kutip paragraf atau teks yang dipilih">📖 Kutip Adegan</button>'
				: '';

			const isGuestLocked = !cfg.isLoggedIn && !state.guestStatus.allowed;

			root.innerHTML =
				'<div class="idn-forum-head">' +
					'<h3 class="idn-forum-title">' +
						(isChapterPage ? 'Diskusi Chapter' : 'Forum Diskusi Novel') +
						'<span class="idn-forum-count-badge">' + (isChapterPage && state.scope === 'chapter' ? state.counts.chapter : state.counts.all) + '</span>' +
					'</h3>' +
					'<div class="idn-forum-filters">' +
						chapterFilterHtml +
						'<select class="idn-forum-select" id="idn-sort-select" aria-label="Urutkan komentar">' +
							'<option value="newest"' + (state.sort === 'newest' ? ' selected' : '') + '>Terbaru</option>' +
							'<option value="popular"' + (state.sort === 'popular' ? ' selected' : '') + '>Terpopuler</option>' +
							'<option value="oldest"' + (state.sort === 'oldest' ? ' selected' : '') + '>Terlama</option>' +
						'</select>' +
					'</div>' +
				'</div>' +
				'<div class="idn-forum-controls">' +
					'<div class="idn-forum-tabs">' + tabHtml + '</div>' +
				'</div>' +
				guestBannerHtml +
				'<div class="idn-editor-box" id="idn-editor-box">' +
					(state.replyTo
						? '<div class="idn-reply-banner"><span>Membalas <strong>@' + escHtml(state.replyTo.author) + '</strong></span><button type="button" class="idn-reply-cancel" id="idn-cancel-reply">✕ Batal</button></div>'
						: '') +
					guestFieldsHtml +
					'<div class="idn-editor-toolbar">' +
						'<div class="idn-tool-group">' +
							'<button type="button" class="idn-tool-btn" data-tag="b" title="Tebal"><strong>B</strong></button>' +
							'<button type="button" class="idn-tool-btn" data-tag="i" title="Miring"><em>I</em></button>' +
							'<button type="button" class="idn-tool-btn" data-tag="quote" title="Kutipan">❝ Kutip</button>' +
							'<button type="button" class="idn-tool-btn" data-tag="spoiler" title="Sembunyikan Spoiler">👁️ Spoiler</button>' +
							'<button type="button" class="idn-tool-btn" data-tool="img" title="Sisipkan Gambar/GIF via URL">🖼️ Gambar/GIF</button>' +
							'<button type="button" class="idn-tool-btn" data-tool="emoji" title="Sisipkan Emoji">😊</button>' +
							quoteSceneBtn +
						'</div>' +
						'<div class="idn-tool-group">' +
							'<button type="button" class="idn-tool-btn ' + (state.previewMode ? 'is-active' : '') + '" id="idn-toggle-preview">Pratinjau</button>' +
						'</div>' +
					'</div>' +
					'<div class="idn-emoji-drawer" id="idn-emoji-drawer">' +
						QUICK_EMOJIS.map(function (em) {
							return '<button type="button" class="idn-emoji-pick" data-em="' + em + '">' + em + '</button>';
						}).join('') +
					'</div>' +
					'<div class="idn-img-drawer" id="idn-img-drawer">' +
						'<input type="url" id="idn-img-url-input" placeholder="Tempel link gambar atau GIF (https://... .gif / .jpg / .png / .webp)" />' +
						'<button type="button" class="idn-tool-btn is-active" id="idn-insert-img-btn">Sisipkan</button>' +
					'</div>' +
					'<textarea id="idn-comment-input" class="idn-textarea" maxlength="2500"' +
						(state.previewMode ? ' style="display:none;"' : '') +
						(isGuestLocked ? ' disabled placeholder="Kuota komentar tamu hari ini telah habis. Silakan daftar akun atau masuk untuk berkomentar bebas..."' : ' placeholder="' + (isChapterPage ? 'Tulis pendapatmu tentang bab ini... Gunakan [spoiler]...[/spoiler] jika membocorkan alur!' : 'Tulis ulasan, teori, atau diskusi tentang novel ini...') + '"') +
					'></textarea>' +
					'<div class="idn-preview-pane ' + (state.previewMode ? 'is-open' : '') + '" id="idn-preview-pane"></div>' +
					'<div class="idn-editor-foot">' +
						'<span class="idn-char-count" id="idn-char-count">0 / 2500</span>' +
						'<button type="button" class="idn-submit-btn" id="idn-submit-comment"' + (isGuestLocked ? ' disabled' : '') + '>Kirim Komentar</button>' +
					'</div>' +
				'</div>' +
				'<div class="idn-thread-list" id="idn-thread-list"></div>' +
				'<div class="idn-load-more-wrap" id="idn-load-more-wrap" style="display:none;">' +
					'<button type="button" class="idn-load-more-btn" id="idn-load-more-btn">Muat Komentar Lainnya</button>' +
				'</div>';

			bindShellEvents();
			renderCommentsList();
		}

		function wrapTag(tag) {
			const ta = document.getElementById('idn-comment-input');
			if (!ta || ta.disabled) return;
			const start = ta.selectionStart || 0;
			const end = ta.selectionEnd || 0;
			const val = ta.value;
			const selected = val.slice(start, end) || (tag === 'spoiler' ? 'tulis bocoran cerita di sini' : 'teks');
			const wrapped = '[' + tag + ']' + selected + '[/' + tag + ']';
			ta.value = val.slice(0, start) + wrapped + val.slice(end);
			ta.focus();
			updateCharCount();
		}

		function insertAtCursor(snippet) {
			const ta = document.getElementById('idn-comment-input');
			if (!ta || ta.disabled) return;
			const start = ta.selectionStart || ta.value.length;
			const end = ta.selectionEnd || ta.value.length;
			ta.value = ta.value.slice(0, start) + snippet + ta.value.slice(end);
			ta.focus();
			updateCharCount();
		}

		function updateCharCount() {
			const ta = document.getElementById('idn-comment-input');
			const cc = document.getElementById('idn-char-count');
			if (ta && cc) {
				cc.textContent = ta.value.length + ' / 2500';
			}
		}

		function bindShellEvents() {
			root.querySelectorAll('.idn-forum-tab').forEach(function (btn) {
				btn.addEventListener('click', function () {
					state.scope = btn.dataset.scope;
					state.filterChapter = '';
					state.page = 1;
					loadComments(false);
				});
			});

			const sortSel = document.getElementById('idn-sort-select');
			if (sortSel) {
				sortSel.addEventListener('change', function () {
					state.sort = sortSel.value;
					state.page = 1;
					loadComments(false);
				});
			}

			const chapSel = document.getElementById('idn-chap-filter');
			if (chapSel) {
				chapSel.addEventListener('change', function () {
					if (chapSel.value) {
						state.scope = 'specific_chapter';
						state.filterChapter = chapSel.value;
					} else {
						state.scope = 'all';
						state.filterChapter = '';
					}
					state.page = 1;
					loadComments(false);
				});
			}

			root.querySelectorAll('[data-auth]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					openAuthModal(btn.dataset.auth);
				});
			});

			const cancelReply = document.getElementById('idn-cancel-reply');
			if (cancelReply) {
				cancelReply.addEventListener('click', function () {
					state.replyTo = null;
					renderShell();
				});
			}

			root.querySelectorAll('[data-tag]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					wrapTag(btn.dataset.tag);
				});
			});

			root.querySelectorAll('[data-tool]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const tool = btn.dataset.tool;
					if (tool === 'emoji') {
						document.getElementById('idn-emoji-drawer')?.classList.toggle('is-open');
					} else if (tool === 'img') {
						document.getElementById('idn-img-drawer')?.classList.toggle('is-open');
					} else if (tool === 'scene') {
						let quotedText = (window.getSelection ? window.getSelection().toString() : '').trim();
						if (!quotedText) {
							const selectedP = document.querySelector('.reading-content .is-p-selected');
							if (selectedP) quotedText = selectedP.textContent.trim();
						}
						if (!quotedText) {
							alert('Sorot/blok kalimat atau ketuk satu paragraf di cerita terlebih dahulu untuk mengutipnya.');
							return;
						}
						insertAtCursor('[quote]' + quotedText.slice(0, 320) + '[/quote]\n');
					}
				});
			});

			root.querySelectorAll('.idn-emoji-pick').forEach(function (btn) {
				btn.addEventListener('click', function () {
					insertAtCursor(btn.dataset.em);
				});
			});

			const insertImgBtn = document.getElementById('idn-insert-img-btn');
			if (insertImgBtn) {
				insertImgBtn.addEventListener('click', function () {
					const inp = document.getElementById('idn-img-url-input');
					const url = (inp?.value || '').trim();
					if (!/^https?:\/\/.+/i.test(url)) {
						alert('Masukkan URL gambar atau GIF yang valid (diawali https://).');
						return;
					}
					insertAtCursor('\n[img]' + url + '[/img]\n');
					inp.value = '';
					document.getElementById('idn-img-drawer')?.classList.remove('is-open');
				});
			}

			const togglePrev = document.getElementById('idn-toggle-preview');
			if (togglePrev) {
				togglePrev.addEventListener('click', function () {
					const ta = document.getElementById('idn-comment-input');
					const pv = document.getElementById('idn-preview-pane');
					state.previewMode = !state.previewMode;
					togglePrev.classList.toggle('is-active', state.previewMode);
					if (state.previewMode) {
						pv.innerHTML = ta.value.trim() ? clientPreviewFormat(ta.value) : '<em>Belum ada teks untuk dipratinjau.</em>';
						ta.style.display = 'none';
						pv.classList.add('is-open');
					} else {
						pv.classList.remove('is-open');
						ta.style.display = 'block';
					}
				});
			}

			const ta = document.getElementById('idn-comment-input');
			if (ta) {
				ta.addEventListener('input', updateCharCount);
			}

			const submitBtn = document.getElementById('idn-submit-comment');
			if (submitBtn) {
				submitBtn.addEventListener('click', handleSubmitComment);
			}

			const loadMoreBtn = document.getElementById('idn-load-more-btn');
			if (loadMoreBtn) {
				loadMoreBtn.addEventListener('click', function () {
					state.page += 1;
					loadComments(true);
				});
			}
		}

		function handleSubmitComment() {
			const ta = document.getElementById('idn-comment-input');
			const submitBtn = document.getElementById('idn-submit-comment');
			const content = (ta?.value || '').trim();
			if (content.length < 2) {
				alert('Tulis komentar minimal 2 karakter.');
				return;
			}

			const payload = {
				post_id: state.postId,
				parent_id: state.replyTo ? state.replyTo.id : 0,
				content: content,
				chapter_slug: isChapterPage ? activeChapterSlug : '',
				chapter_title: isChapterPage ? activeChapterTitle : '',
				chapter_url: isChapterPage ? activeChapterUrl : ''
			};

			if (!cfg.isLoggedIn) {
				const gName = (document.getElementById('idn-guest-name')?.value || '').trim();
				const gEmail = (document.getElementById('idn-guest-email')?.value || '').trim();
				if (gName.length < 2) {
					alert('Masukkan nama tampilan Anda terlebih dahulu.');
					return;
				}
				payload.guest_name = gName;
				payload.guest_email = gEmail;
			}

			submitBtn.disabled = true;
			submitBtn.textContent = 'Mengirim...';

			apiPost('idn_forum_submit', payload)
				.then(function (res) {
					if (!res.success) {
						if (res.data && res.data.guestStatus) {
							state.guestStatus = res.data.guestStatus;
							renderShell();
						}
						alert((res.data && res.data.message) || 'Gagal mengirim komentar.');
						return;
					}
					if (res.data && res.data.guestStatus) {
						state.guestStatus = res.data.guestStatus;
					}
					state.replyTo = null;
					state.previewMode = false;
					state.page = 1;
					loadComments(false);
				})
				.catch(function () {
					alert('Koneksi bermasalah. Silakan coba lagi.');
				})
				.finally(function () {
					if (submitBtn) {
						submitBtn.disabled = false;
						submitBtn.textContent = 'Kirim Komentar';
					}
				});
		}

		function renderSingleCard(item, depth) {
			const badgesHtml = (item.badges || [])
				.map(function (b) {
					return '<span class="idn-badge ' + escHtml(b.class) + '">' + escHtml(b.label) + '</span>';
				})
				.join('');

			const pinBadge = item.pinned ? '<span class="idn-badge is-pin">📌 Disematkan</span>' : '';

			const chapTag =
				!isChapterPage && item.chapterTitle
					? '<a class="idn-cmt-chap-tag" href="' + escHtml(item.chapterUrl || '#') + '">📖 ' + escHtml(item.chapterTitle) + '</a>'
					: '';

			const emojiBtnsHtml = Object.keys(EMOJI_MAP)
				.map(function (ek) {
					const cnt = (item.emojis && item.emojis[ek]) || 0;
					const active = (item.myEmojis || []).indexOf(ek) !== -1;
					if (cnt <= 0 && !active) return '';
					return (
						'<button type="button" class="idn-react-btn ' + (active ? 'is-active' : '') + '" data-react="emoji" data-emoji="' + ek + '" title="' + EMOJI_MAP[ek].label + '">' +
							EMOJI_MAP[ek].icon + ' <span>' + cnt + '</span>' +
						'</button>'
					);
				})
				.join('');

			const popoverItems = Object.keys(EMOJI_MAP)
				.map(function (ek) {
					return '<button type="button" data-react="emoji" data-emoji="' + ek + '" title="' + EMOJI_MAP[ek].label + '">' + EMOJI_MAP[ek].icon + '</button>';
				})
				.join('');

			let adminActions = '';
			if (cfg.isAdmin && depth === 0) {
				adminActions += '<button type="button" class="idn-act-link" data-act="pin">' + (item.pinned ? 'Lepas Pin' : '📌 Pin') + '</button>';
			}
			if (item.canEdit) {
				adminActions += '<button type="button" class="idn-act-link" data-act="edit">Edit</button>';
			}
			if (item.canDelete) {
				adminActions += '<button type="button" class="idn-act-link" data-act="delete">Hapus</button>';
			}

			let repliesHtml = '';
			if (item.replies && item.replies.length > 0) {
				const maxPreview = 2;
				const hasCollapsed = depth === 0 && item.replies.length > maxPreview;
				const innerCards = item.replies
					.map(function (rep, idx) {
						const hiddenAttr = hasCollapsed && idx >= maxPreview ? ' data-collapsed-reply="1" style="display:none;"' : '';
						return '<div' + hiddenAttr + '>' + renderSingleCard(rep, depth + 1) + '</div>';
					})
					.join('');

				const expandBtn = hasCollapsed
					? '<button type="button" class="idn-toggle-replies-btn" data-expand-replies="1">▾ Lihat ' + (item.replies.length - maxPreview) + ' balasan lainnya</button>'
					: '';

				repliesHtml = '<div class="idn-replies-wrap">' + innerCards + expandBtn + '</div>';
			}

			return (
				'<article class="idn-cmt-card ' + (item.pinned ? 'is-pinned' : '') + '" data-cid="' + item.id + '">' +
					'<div class="idn-cmt-top">' +
						'<div class="idn-cmt-author-wrap">' +
							'<img class="idn-cmt-avatar" src="' + escHtml(item.avatar) + '" alt="" loading="lazy" />' +
							'<div class="idn-cmt-meta">' +
								'<div class="idn-cmt-name-row">' +
									'<span class="idn-cmt-author">' + escHtml(item.author) + '</span>' +
									pinBadge +
									badgesHtml +
								'</div>' +
								'<div class="idn-cmt-sub">' +
									'<span>' + escHtml(item.timeAgo) + (item.edited ? ' • <em>diedit</em>' : '') + '</span>' +
									chapTag +
								'</div>' +
							'</div>' +
						'</div>' +
					'</div>' +
					'<div class="idn-cmt-body">' + item.htmlContent + '</div>' +
					'<div class="idn-cmt-footer">' +
						'<div class="idn-react-bar">' +
							'<button type="button" class="idn-react-btn ' + (item.myUp ? 'is-active' : '') + '" data-react="upvote" title="Upvote">' +
								'▲ <span>' + item.upvotes + '</span>' +
							'</button>' +
							'<button type="button" class="idn-react-btn ' + (item.myLike ? 'is-active' : '') + '" data-react="like" title="Suka">' +
								'♥ <span>' + item.likes + '</span>' +
							'</button>' +
							emojiBtnsHtml +
							'<button type="button" class="idn-react-btn" data-open-react-pop="1" title="Tambah Reaksi Emoji">+ 😊</button>' +
							'<div class="idn-react-popover">' + popoverItems + '</div>' +
						'</div>' +
						'<div class="idn-cmt-actions">' +
							'<button type="button" class="idn-act-link" data-act="reply">Balas</button>' +
							adminActions +
							'<button type="button" class="idn-act-link" data-act="report">Laporkan</button>' +
						'</div>' +
					'</div>' +
					repliesHtml +
				'</article>'
			);
		}

		function findCommentById(list, cid) {
			for (let i = 0; i < list.length; i++) {
				if (list[i].id === cid) return list[i];
				if (list[i].replies && list[i].replies.length) {
					const found = findCommentById(list[i].replies, cid);
					if (found) return found;
				}
			}
			return null;
		}

		function renderCommentsList() {
			const listEl = document.getElementById('idn-thread-list');
			const moreWrap = document.getElementById('idn-load-more-wrap');
			if (!listEl) return;

			if (!state.items.length) {
				listEl.innerHTML =
					'<div class="idn-forum-empty">' +
						(isChapterPage && state.scope === 'chapter'
							? 'Belum ada komentar untuk bab ini. Jadilah yang pertama memulai diskusi!'
							: 'Belum ada diskusi pada kategori ini.') +
					'</div>';
			} else {
				listEl.innerHTML = state.items.map(function (it) { return renderSingleCard(it, 0); }).join('');
			}

			if (moreWrap) {
				moreWrap.style.display = state.hasMore ? 'block' : 'none';
			}

			bindCardInteractions(listEl);
		}

		function bindCardInteractions(container) {
			container.querySelectorAll('.idn-cmt-spoiler').forEach(function (sp) {
				sp.addEventListener('click', function () {
					const open = sp.classList.toggle('is-revealed');
					sp.setAttribute('aria-expanded', open ? 'true' : 'false');
				});
			});

			container.querySelectorAll('.idn-cmt-media img').forEach(function (img) {
				img.addEventListener('click', function () {
					lightbox.querySelector('img').src = img.src;
					lightbox.classList.add('is-open');
				});
			});

			container.querySelectorAll('[data-expand-replies]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const wrap = btn.closest('.idn-replies-wrap');
					wrap.querySelectorAll('[data-collapsed-reply]').forEach(function (el) {
						el.style.display = 'block';
					});
					btn.remove();
				});
			});

			container.querySelectorAll('[data-open-react-pop]').forEach(function (btn) {
				btn.addEventListener('click', function (e) {
					e.stopPropagation();
					const pop = btn.parentElement.querySelector('.idn-react-popover');
					document.querySelectorAll('.idn-react-popover.is-open').forEach(function (p) {
						if (p !== pop) p.classList.remove('is-open');
					});
					pop?.classList.toggle('is-open');
				});
			});

			container.querySelectorAll('[data-react]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const card = btn.closest('.idn-cmt-card');
					const cid = parseInt(card.dataset.cid, 10);
					const reactType = btn.dataset.react;
					const emojiKey = btn.dataset.emoji || '';

					apiPost('idn_forum_react', {
						comment_id: cid,
						react_type: reactType,
						emoji_key: emojiKey
					}).then(function (res) {
						if (!res.success) return;
						const target = findCommentById(state.items, cid);
						if (target) {
							target.upvotes = res.data.upvotes;
							target.likes = res.data.likes;
							target.emojis = res.data.emojis;
							target.myUp = res.data.myUp;
							target.myLike = res.data.myLike;
							target.myEmojis = res.data.myEmojis;
							renderCommentsList();
						}
					});
				});
			});

			container.querySelectorAll('[data-act]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const card = btn.closest('.idn-cmt-card');
					const cid = parseInt(card.dataset.cid, 10);
					const act = btn.dataset.act;
					const item = findCommentById(state.items, cid);
					if (!item) return;

					if (act === 'reply') {
						state.replyTo = { id: item.id, author: item.author };
						renderShell();
						const ta = document.getElementById('idn-comment-input');
						if (ta && !ta.disabled) {
							if (!ta.value.includes('@' + item.author)) {
								ta.value = '@' + item.author.replace(/\s+/g, '') + ' ' + ta.value;
							}
							ta.focus();
							updateCharCount();
						}
						document.getElementById('idn-editor-box')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
					} else if (act === 'pin') {
						apiPost('idn_forum_pin', { comment_id: cid }).then(function (res) {
							if (res.success) loadComments(false);
						});
					} else if (act === 'edit') {
						const bodyEl = card.querySelector('.idn-cmt-body');
						bodyEl.innerHTML =
							'<div class="idn-inline-edit">' +
								'<textarea>' + escHtml(item.rawContent) + '</textarea>' +
								'<div class="idn-inline-edit__btns">' +
									'<button type="button" class="idn-tool-btn" data-edit-cancel="1">Batal</button>' +
									'<button type="button" class="idn-tool-btn is-active" data-edit-save="1">Simpan Perubahan</button>' +
								'</div>' +
							'</div>';
						bodyEl.querySelector('[data-edit-cancel]').addEventListener('click', function () {
							renderCommentsList();
						});
						bodyEl.querySelector('[data-edit-save]').addEventListener('click', function () {
							const newTxt = bodyEl.querySelector('textarea').value.trim();
							apiPost('idn_forum_edit', { comment_id: cid, content: newTxt }).then(function (res) {
								if (!res.success) {
									alert((res.data && res.data.message) || 'Gagal mengedit komentar.');
									return;
								}
								item.rawContent = res.data.rawContent;
								item.htmlContent = res.data.htmlContent;
								item.edited = true;
								renderCommentsList();
							});
						});
					} else if (act === 'delete') {
						if (!confirm('Hapus komentar ini?')) return;
						apiPost('idn_forum_delete', { comment_id: cid }).then(function (res) {
							if (res.success) loadComments(false);
						});
					} else if (act === 'report') {
						const reason = prompt('Alasan melaporkan komentar ini? (Contoh: Spoiler tanpa tag / Spam / Kata kasar)', 'Spoiler tanpa tag');
						if (reason === null) return;
						apiPost('idn_forum_report', { comment_id: cid, reason: reason }).then(function (res) {
							alert((res.data && res.data.message) || 'Laporan terkirim.');
						});
					}
				});
			});
		}

		document.addEventListener('click', function () {
			document.querySelectorAll('.idn-react-popover.is-open').forEach(function (p) {
				p.classList.remove('is-open');
			});
		});

		function loadComments(append) {
			apiPost('idn_forum_fetch', {
				post_id: state.postId,
				scope: state.scope,
				chapter_slug: activeChapterSlug,
				filter_chapter: state.filterChapter,
				sort: state.sort,
				page: state.page
			}).then(function (res) {
				if (!res.success) return;
				const d = res.data;
				state.items = append ? state.items.concat(d.items || []) : (d.items || []);
				state.hasMore = Boolean(d.hasMore);
				state.counts = d.counts || state.counts;
				state.chapters = d.chapters || state.chapters;
				if (d.guestStatus) state.guestStatus = d.guestStatus;
				renderShell();
			});
		}

		renderShell();
		loadComments(false);
	});
})();

/* ==========================================================================
   SYNC ANGKA TOMBOL HERO ("X comments") & AUTO-SCROLL HALUS KE FORUM DISKUSI
   ========================================================================== */
(function () {
	'use strict';

	function syncHeroCommentCount(total) {
		if (typeof total !== 'number' || isNaN(total)) return;
		document.querySelectorAll('.manga-action .count-comment .action_detail span, .manga-action .count-comment a').forEach(function (el) {
			if (el.children.length > 0) return;
			const txt = (el.textContent || '').trim();
			if (/comments?|komentar/i.test(txt)) {
				el.textContent = total + ' comments';
			}
		});
	}

	function scrollToForumSmooth() {
		const target = document.getElementById('idn-forum-root')
			|| document.getElementById('manga-discussion')
			|| document.getElementById('comments');
		if (!target) return;

		const header = document.getElementById('idn-app-header');
		const offset = (header ? header.offsetHeight : 60) + 16;
		const topPos = target.getBoundingClientRect().top + window.pageYOffset - offset;

		window.scrollTo({
			top: Math.max(0, topPos),
			behavior: 'smooth'
		});

		setTimeout(function () {
			const input = document.getElementById('idn-comment-input');
			if (input && !input.disabled) {
				input.focus({ preventScroll: true });
			}
		}, 550);
	}

	// 1. Tangkap klik pada seluruh kotak tombol "comments" di halaman info novel
	document.addEventListener('click', function (e) {
		const btn = e.target && e.target.closest ? e.target.closest('.manga-action .count-comment') : null;
		if (!btn) return;
		e.preventDefault();
		e.stopPropagation();
		scrollToForumSmooth();
	}, true);

	// 2. Dengarkan hasil fetch AJAX idn_forum_fetch untuk menyamakan angka komentar secara real-time
	if (typeof window.fetch === 'function') {
		const origFetch = window.fetch;
		window.fetch = function (input, init) {
			const p = origFetch.apply(this, arguments);
			try {
				const bodyStr = init && typeof init.body === 'string' ? init.body : '';
				if (bodyStr.indexOf('action=idn_forum_fetch') !== -1 || bodyStr.indexOf('action=idn_forum_submit') !== -1) {
					p.then(function (resp) {
						return resp.clone().json();
					}).then(function (json) {
						if (json && json.success && json.data && json.data.counts) {
							syncHeroCommentCount(Number(json.data.counts.all || 0));
						}
					}).catch(function () {});
				}
			} catch (err) {}
			return p;
		};
	}

	// 3. Sinkronkan juga dari badge angka judul forum begitu elemennya selesai dirender
	document.addEventListener('DOMContentLoaded', function () {
		const root = document.getElementById('idn-forum-root');
		if (!root || typeof MutationObserver === 'undefined') return;
		const obs = new MutationObserver(function () {
			const badge = root.querySelector('.idn-forum-count-badge');
			if (badge) {
				const num = parseInt((badge.textContent || '').trim(), 10);
				if (!isNaN(num)) {
					syncHeroCommentCount(num);
				}
			}
		});
		obs.observe(root, { childList: true, subtree: true });
	});
})();