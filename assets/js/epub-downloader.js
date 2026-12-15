(function () {
	'use strict';

	const ICO_DOWNLOAD =
		'<svg class="idn-epub-ico" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
		'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>' +
		'<polyline points="7 10 12 15 17 10"/>' +
		'<line x1="12" y1="15" x2="12" y2="3"/>' +
		'</svg>';

	const ICO_CLOSE =
		'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
		'<line x1="18" y1="6" x2="6" y2="18"/>' +
		'<line x1="6" y1="6" x2="18" y2="18"/>' +
		'</svg>';

	const ICO_LOCK =
		'<svg class="idn-epub-ico" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
		'<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>' +
		'<path d="M7 11V7a5 5 0 0 1 10 0v4"/>' +
		'</svg>';

	function initEpubDownloader() {
		if (document.querySelector('.reading-content')) return;

		const cfg = window.IDN_EPUB_CFG || {};
		const ajaxUrl = cfg.ajaxUrl || '/wp-admin/admin-ajax.php';
		let novelId = parseInt(cfg.novelId, 10) || 0;

		if (!novelId) {
			const m = document.body.className.match(/postid-(\d+)/);
			if (m) novelId = parseInt(m[1], 10);
		}
		if (!novelId) return;

		const novelTitle =
			cfg.novelTitle ||
			(document.querySelector('.post-title h1')?.textContent || document.title).trim();

		const esc = (s) =>
			String(s || '').replace(/[&<>"']/g, (c) => ({
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#39;',
			}[c]));

		// 1. Pasang tombol Unduh EPUB menyatu dengan blok aksi Hero (.idn-hero-actions)
		function getOrCreateWrap() {
			let wrap = document.getElementById('idn-epub-trigger-wrap');
			if (!wrap) {
				wrap = document.createElement('div');
				wrap.id = 'idn-epub-trigger-wrap';
				wrap.className = 'idn-epub-trigger-wrap';
				wrap.innerHTML =
					'<button type="button" id="idn-epub-open-btn" class="idn-epub-trigger-btn">' +
						ICO_DOWNLOAD +
						'<span>Unduh EPUB</span>' +
					'</button>';
				wrap.querySelector('#idn-epub-open-btn').addEventListener('click', openModal);
			}
			return wrap;
		}

		function mountButton() {
			const heroActions = document.querySelector('.idn-hero-actions');
			if (heroActions && heroActions.parentNode) {
				const wrap = getOrCreateWrap();
				wrap.classList.add('is-in-hero');
				if (heroActions.nextSibling !== wrap) {
					heroActions.parentNode.insertBefore(wrap, heroActions.nextSibling);
				}
				return true;
			}

			if (document.getElementById('idn-epub-trigger-wrap')) return true;

			const host =
				document.querySelector('.idn-profile-actions') ||
				document.querySelector('.summary_content') ||
				document.querySelector('.profile-manga');

			if (!host) return false;

			const wrap = getOrCreateWrap();
			wrap.classList.toggle('is-in-hero', Boolean(host.closest('.profile-manga')));

			if (host.classList.contains('idn-profile-actions')) {
				host.appendChild(wrap);
			} else {
				const initLinks = host.querySelector('#init-links, .manga-action');
				if (initLinks && initLinks.parentNode) {
					initLinks.parentNode.insertBefore(wrap, initLinks.nextSibling);
				} else {
					host.appendChild(wrap);
				}
			}
			return true;
		}

		setTimeout(mountButton, 120);
		setTimeout(mountButton, 420);

		// 2. Bangun Modal Ringkas
		const backdrop = document.createElement('div');
		backdrop.className = 'idn-epub-modal-backdrop';
		backdrop.id = 'idn-epub-modal-backdrop';
		backdrop.setAttribute('aria-hidden', 'true');
		backdrop.innerHTML =
			'<div class="idn-epub-modal" role="dialog" aria-modal="true" aria-labelledby="idn-epub-m-title">' +
				'<div class="idn-epub-modal__head">' +
					'<h3 class="idn-epub-modal__title" id="idn-epub-m-title">Unduh EPUB</h3>' +
					'<button type="button" class="idn-epub-modal__close" id="idn-epub-close-btn" aria-label="Tutup">' + ICO_CLOSE + '</button>' +
				'</div>' +
				'<div class="idn-epub-modal__body" id="idn-epub-modal-body"></div>' +
			'</div>';
		document.body.appendChild(backdrop);

		const modalBody = document.getElementById('idn-epub-modal-body');
		let pollTimer = null;

		function clearTimers() {
			if (pollTimer) {
				clearTimeout(pollTimer);
				pollTimer = null;
			}
		}

		function closeModal() {
			clearTimers();
			backdrop.classList.remove('is-open');
			backdrop.setAttribute('aria-hidden', 'true');
		}

		function openModal() {
			backdrop.classList.add('is-open');
			backdrop.setAttribute('aria-hidden', 'false');
			fetchStatus();
		}

		document.getElementById('idn-epub-close-btn').addEventListener('click', closeModal);
		backdrop.addEventListener('click', function (e) {
			if (e.target === backdrop) closeModal();
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && backdrop.classList.contains('is-open')) {
				closeModal();
			}
		});

		function renderLoading() {
			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(novelTitle) + '</p>' +
				'<div class="idn-epub-status-line is-busy"><span class="idn-epub-dot"></span><span>Memeriksa berkas</span></div>' +
				'<button type="button" class="idn-epub-action-btn" disabled>' +
					'<span class="idn-epub-spinner"></span><span>Memuat...</span>' +
				'</button>';
		}

		function renderError(msg) {
			clearTimers();
			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(novelTitle) + '</p>' +
				'<div class="idn-epub-error">' + esc(msg || 'Gagal memproses berkas EPUB.') + '</div>' +
				'<button type="button" class="idn-epub-action-btn" id="idn-epub-retry-btn">Coba lagi</button>';

			const retry = document.getElementById('idn-epub-retry-btn');
			if (retry) retry.addEventListener('click', fetchStatus);
		}

		function renderReady(data) {
			clearTimers();
			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(data.novelTitle || novelTitle) + '</p>' +
				'<div class="idn-epub-status-line is-ready"><span class="idn-epub-dot"></span><span>Siap diunduh</span></div>' +
				'<dl class="idn-epub-specs">' +
					'<div class="idn-epub-spec-row"><dt>Chapter</dt><dd>' + esc(data.chapterCount) + '</dd></div>' +
					'<div class="idn-epub-spec-row"><dt>Ukuran</dt><dd>' + esc(data.fileSizeText) + '</dd></div>' +
					'<div class="idn-epub-spec-row"><dt>Diunduh</dt><dd>' + esc(data.downloadCount) + ' kali</dd></div>' +
				'</dl>' +
				'<a href="' + esc(data.downloadUrl) + '" class="idn-epub-action-btn" id="idn-epub-dl-now">' +
					ICO_DOWNLOAD + '<span>Unduh (.epub)</span>' +
				'</a>';
		}

		function renderEmpty(data) {
			clearTimers();
			const chCount = parseInt(data.chapterCount, 10) || 0;

			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(data.novelTitle || novelTitle) + '</p>' +
				'<div class="idn-epub-status-line"><span class="idn-epub-dot"></span><span>Belum dibuat</span></div>' +
				'<dl class="idn-epub-specs">' +
					'<div class="idn-epub-spec-row"><dt>Chapter</dt><dd>' + esc(chCount) + '</dd></div>' +
				'</dl>' +
				'<button type="button" class="idn-epub-action-btn" id="idn-epub-gen-btn" ' + (chCount <= 0 ? 'disabled' : '') + '>' +
					ICO_DOWNLOAD + '<span>Buat &amp; Unduh EPUB</span>' +
				'</button>';

			const genBtn = document.getElementById('idn-epub-gen-btn');
			if (genBtn && chCount > 0) {
				genBtn.addEventListener('click', triggerGenerate);
			}
		}

		function renderReadLimitLocked(data) {
			clearTimers();
			const chCount = parseInt(data.chapterCount, 10) || 0;
			const readCount = parseInt(data.readCount, 10) || 0;
			const minChapters = parseInt(data.minChapters, 10) || 30;
			const remaining = parseInt(data.remaining, 10) || Math.max(0, minChapters - readCount);

			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(data.novelTitle || novelTitle) + '</p>' +
				'<div class="idn-epub-status-line">' + ICO_LOCK + '<span>Generate terkunci</span></div>' +
				'<dl class="idn-epub-specs">' +
					'<div class="idn-epub-spec-row"><dt>Chapter</dt><dd>' + esc(chCount) + '</dd></div>' +
					'<div class="idn-epub-spec-row"><dt>Progres baca</dt><dd>' + esc(readCount) + ' / ' + esc(minChapters) + ' chapter</dd></div>' +
				'</dl>' +
				'<button type="button" class="idn-epub-action-btn" disabled>' +
					ICO_LOCK + '<span>Baca ' + esc(remaining) + ' chapter lagi</span>' +
				'</button>';
		}

		function renderGenerating() {
			clearTimers();
			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(novelTitle) + '</p>' +
				'<div class="idn-epub-status-line is-busy"><span class="idn-epub-dot"></span><span>Sedang menyusun</span></div>' +
				'<button type="button" class="idn-epub-action-btn" disabled>' +
					'<span class="idn-epub-spinner"></span><span>Menunggu...</span>' +
				'</button>';

			pollTimer = setTimeout(fetchStatus, 3000);
		}

		function renderLoginRequired() {
			clearTimers();
			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(novelTitle) + '</p>' +
				'<div class="idn-epub-status-line">' + ICO_LOCK + '<span>Perlu masuk akun</span></div>' +
				'<button type="button" class="idn-epub-action-btn" id="idn-epub-login-btn">Masuk</button>';

			const loginBtn = document.getElementById('idn-epub-login-btn');
			if (loginBtn) {
				loginBtn.addEventListener('click', function () {
					closeModal();
					const headerLogin = document.querySelector('[data-target="#form-login"], a[href="#form-login"], .idn-app-login-btn');
					if (headerLogin) headerLogin.click();
				});
			}
		}

		function fetchStatus() {
			renderLoading();
			const body = new URLSearchParams();
			body.append('action', 'idn_epub_status');
			body.append('novel_id', String(novelId));

			fetch(ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString(),
			})
				.then((r) => r.json())
				.then((res) => {
					if (!res || !res.success || !res.data) {
						renderError((res && res.data && res.data.message) || 'Gagal memeriksa status EPUB.');
						return;
					}
					const st = res.data.status;
					if (st === 'ready') renderReady(res.data);
					else if (st === 'generating') renderGenerating();
					else if (st === 'login_required') renderLoginRequired();
					else if (st === 'read_limit_locked') renderReadLimitLocked(res.data);
					else renderEmpty(res.data);
				})
				.catch(() => renderError('Gagal terhubung ke server.'));
		}

		function triggerGenerate() {
			clearTimers();
			modalBody.innerHTML =
				'<p class="idn-epub-novel-name">' + esc(novelTitle) + '</p>' +
				'<div class="idn-epub-status-line is-busy"><span class="idn-epub-dot"></span><span>Menyusun berkas</span></div>' +
				'<button type="button" class="idn-epub-action-btn" disabled>' +
					'<span class="idn-epub-spinner"></span><span>Memproses...</span>' +
				'</button>';

			const body = new URLSearchParams();
			body.append('action', 'idn_epub_generate');
			body.append('novel_id', String(novelId));

			fetch(ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString(),
			})
				.then((r) => r.json())
				.then((res) => {
					if (!res || !res.success || !res.data) {
						renderError((res && res.data && res.data.message) || 'Gagal menyusun EPUB.');
						return;
					}
					if (res.data.status === 'generating') {
						renderGenerating();
						return;
					}
					renderReady(res.data);
					if (res.data.downloadUrl) {
						window.location.href = res.data.downloadUrl;
					}
				})
				.catch(() => renderError('Proses terputus atau melebihi batas waktu server.'));
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initEpubDownloader);
	} else {
		initEpubDownloader();
	}
})();
