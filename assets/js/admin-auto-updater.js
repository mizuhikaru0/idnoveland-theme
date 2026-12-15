document.addEventListener('DOMContentLoaded', function () {
	if (typeof IDN_AU === 'undefined') return;

	const noticeEl = document.getElementById('idn-au-notice');

	function showNotice(msg, type = 'info') {
		noticeEl.textContent = msg;
		noticeEl.className = 'idn-au-notice is-' + type;
		noticeEl.style.display = 'block';
		window.scrollTo({ top: 0, behavior: 'smooth' });
	}

	async function postAjax(action, dataObj = {}) {
		const fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', IDN_AU.nonce);
		Object.keys(dataObj).forEach((k) => fd.append(k, dataObj[k]));
		const res = await fetch(IDN_AU.ajaxUrl, { method: 'POST', body: fd });
		return res.json();
	}

	// Navigasi Tab
	document.querySelectorAll('.idn-au-tab').forEach((btn) => {
		btn.addEventListener('click', () => {
			document.querySelectorAll('.idn-au-tab').forEach((b) => b.classList.remove('is-active'));
			document.querySelectorAll('.idn-au-panel').forEach((p) => p.classList.remove('is-active'));
			btn.classList.add('is-active');
			const target = document.getElementById('tab-' + btn.dataset.tab);
			if (target) target.classList.add('is-active');
		});
	});

	// Simpan Sumber Auto-Cron (Opsi 2)
	const feedForm = document.getElementById('idn-au-feed-form');
	if (feedForm) {
		feedForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const fd = new FormData(feedForm);
			fd.append('action', 'idn_au_save_feed');
			fd.append('nonce', IDN_AU.nonce);
			if (!document.getElementById('au-active').checked) {
				fd.set('active', '0');
			}
			const res = await fetch(IDN_AU.ajaxUrl, { method: 'POST', body: fd });
			const json = await res.json();
			if (json.success) {
				showNotice(json.data.message, 'success');
				setTimeout(() => location.reload(), 700);
			} else {
				showNotice((json.data && json.data.message) || 'Gagal menyimpan.', 'error');
			}
		});
	}

	// Reset Form
	const resetBtn = document.getElementById('idn-au-reset-form-btn');
	if (resetBtn) {
		resetBtn.addEventListener('click', () => {
			feedForm.reset();
			document.getElementById('au-feed-id').value = '';
		});
	}

	// Uji Selector TOC
	const testBtn = document.getElementById('idn-au-test-feed-btn');
	const testBox = document.getElementById('idn-au-test-result');
	if (testBtn) {
		testBtn.addEventListener('click', async () => {
			testBtn.disabled = true;
			testBtn.textContent = 'Menguji...';
			testBox.style.display = 'block';
			testBox.textContent = 'Menghubungi URL sumber...';
			try {
				const json = await postAjax('idn_au_test_feed', {
					toc_url: document.getElementById('au-toc-url').value,
					link_selector: document.getElementById('au-link-selector').value,
					order_mode: document.getElementById('au-order-mode').value,
					next_selector: document.getElementById('au-next-selector').value,
				});
				if (!json.success) {
					testBox.innerHTML = '<strong style="color:#b91c1c;">Gagal:</strong> ' + ((json.data && json.data.message) || 'Error');
				} else {
					const items = (json.data.sample || [])
						.map((it) => `<li><strong>${it.title || '(Tanpa judul)'}</strong><br><small>${it.url}</small></li>`)
						.join('');
					testBox.innerHTML = `<strong>✅ Berhasil! Ditemukan ${json.data.total} chapter.</strong> 5 urutan pertama yang akan diproses:<ul>${items}</ul>`;
				}
			} catch (err) {
				testBox.textContent = 'Terjadi kesalahan jaringan.';
			} finally {
				testBtn.disabled = false;
				testBtn.textContent = '🔍 Uji Selector TOC';
			}
		});
	}

	// Aksi Daftar Sumber (Edit, Toggle, Hapus, Jalankan)
	document.querySelectorAll('.idn-au-edit-feed').forEach((btn) => {
		btn.addEventListener('click', () => {
			const feed = (IDN_AU.feeds || []).find((f) => f.id === btn.dataset.id);
			if (!feed) return;
			document.getElementById('au-feed-id').value = feed.id;
			document.getElementById('au-manga-id').value = feed.manga_id;
			document.getElementById('au-toc-url').value = feed.toc_url;
			document.getElementById('au-source-lang').value = feed.source_lang;
			document.getElementById('au-publish-mode').value = feed.publish_mode;
			document.getElementById('au-link-selector').value = feed.link_selector;
			document.getElementById('au-next-selector').value = feed.next_selector || '';
			document.getElementById('au-order-mode').value = feed.order_mode;
			document.getElementById('au-content-selector').value = feed.content_selector;
			document.getElementById('au-title-selector').value = feed.title_selector;
			document.getElementById('au-max-per-run').value = feed.max_per_run;
			document.getElementById('au-active').checked = Boolean(Number(feed.active));
			document.getElementById('au-glossary').value = feed.glossary || '';
			document.getElementById('au-remove-patterns').value = feed.remove_patterns || '';
			showNotice('Mode edit sumber aktif. Ubah kolom lalu klik Simpan Sumber.', 'info');
		});
	});

	document.querySelectorAll('.idn-au-toggle-feed').forEach((btn) => {
		btn.addEventListener('click', async () => {
			const json = await postAjax('idn_au_toggle_feed', { feed_id: btn.dataset.id });
			if (json.success) location.reload();
		});
	});

	document.querySelectorAll('.idn-au-del-feed').forEach((btn) => {
		btn.addEventListener('click', async () => {
			if (!confirm('Hapus sumber Auto-Cron ini?')) return;
			const json = await postAjax('idn_au_delete_feed', { feed_id: btn.dataset.id });
			if (json.success) location.reload();
		});
	});

	async function runCycle(feedId, triggerBtn) {
		const prevText = triggerBtn.textContent;
		triggerBtn.disabled = true;
		triggerBtn.textContent = '⏳ Memproses...';
		showNotice('Sedang mengecek & menerjemahkan chapter baru (mohon tunggu 15–60 detik)...', 'info');
		try {
			const json = await postAjax('idn_au_run_now', { feed_id: feedId });
			if (json.success) {
				showNotice(json.data.message, 'success');
				setTimeout(() => location.reload(), 1200);
			} else {
				showNotice((json.data && json.data.message) || 'Gagal memproses.', 'error');
			}
		} catch (e) {
			showNotice('Koneksi terputus atau melebihi batas waktu server.', 'error');
		} finally {
			triggerBtn.disabled = false;
			triggerBtn.textContent = prevText;
		}
	}

	const runAllBtn = document.getElementById('idn-au-run-all-btn');
	if (runAllBtn) {
		runAllBtn.addEventListener('click', () => runCycle('', runAllBtn));
	}
	document.querySelectorAll('.idn-au-run-one').forEach((btn) => {
		btn.addEventListener('click', () => runCycle(btn.dataset.id, btn));
	});

	// TAB 2 (OPSI 1): Preset & Impor 1 URL
	const presetSel = document.getElementById('au-s-preset');
	if (presetSel) {
		presetSel.addEventListener('change', () => {
			const feed = (IDN_AU.feeds || []).find((f) => f.id === presetSel.value);
			if (!feed) return;
			document.getElementById('au-s-manga').value = feed.manga_id;
			document.getElementById('au-s-lang').value = feed.source_lang;
			document.getElementById('au-s-content-sel').value = feed.content_selector;
			document.getElementById('au-s-title-sel').value = feed.title_selector;
			document.getElementById('au-s-glossary').value = feed.glossary || '';
		});
	}

	const fetchSingleBtn = document.getElementById('idn-au-fetch-single-btn');
	if (fetchSingleBtn) {
		fetchSingleBtn.addEventListener('click', async () => {
			const url = document.getElementById('au-s-url').value.trim();
			if (!url) return showNotice('Masukkan URL chapter sumber terlebih dahulu.', 'error');

			fetchSingleBtn.disabled = true;
			fetchSingleBtn.textContent = '⏳ Menyedot & Menerjemahkan...';
			try {
				const preset = (IDN_AU.feeds || []).find((f) => f.id === presetSel.value);
				const json = await postAjax('idn_au_import_single', {
					url,
					source_lang: document.getElementById('au-s-lang').value,
					content_selector: document.getElementById('au-s-content-sel').value,
					title_selector: document.getElementById('au-s-title-sel').value,
					glossary: document.getElementById('au-s-glossary').value,
					remove_patterns: preset ? preset.remove_patterns || '' : '',
				});
				if (!json.success) {
					showNotice((json.data && json.data.message) || 'Gagal mengimpor.', 'error');
				} else {
					document.getElementById('au-p-name').value = json.data.chapter_name || '';
					document.getElementById('au-p-sub').value = json.data.chapter_subtitle || '';
					document.getElementById('au-p-html').value = json.data.html || '';
					document.getElementById('idn-au-single-preview').style.display = 'block';
					showNotice('Terjemahan selesai! Periksa pratinjau di bawah lalu klik Terbitkan.', 'success');
				}
			} catch (e) {
				showNotice('Terjadi kesalahan saat memproses chapter.', 'error');
			} finally {
				fetchSingleBtn.disabled = false;
				fetchSingleBtn.textContent = '⚡ Sedot & Terjemahkan ke Pratinjau';
			}
		});
	}

	const pubSingleBtn = document.getElementById('idn-au-publish-single-btn');
	if (pubSingleBtn) {
		pubSingleBtn.addEventListener('click', async () => {
			const mangaId = document.getElementById('au-s-manga').value;
			if (!mangaId) return showNotice('Pilih Target Novel terlebih dahulu.', 'error');

			pubSingleBtn.disabled = true;
			const json = await postAjax('idn_au_publish_single', {
				manga_id: mangaId,
				chapter_name: document.getElementById('au-p-name').value,
				chapter_subtitle: document.getElementById('au-p-sub').value,
				html: document.getElementById('au-p-html').value,
				source_url: document.getElementById('au-s-url').value,
			});
			pubSingleBtn.disabled = false;
			if (json.success) {
				showNotice(json.data.message, 'success');
				document.getElementById('idn-au-single-preview').style.display = 'none';
				document.getElementById('au-s-url').value = '';
			} else {
				showNotice((json.data && json.data.message) || 'Gagal menerbitkan.', 'error');
			}
		});
	}

	// TAB 3: Draft Queue
	document.querySelectorAll('.idn-au-pub-draft').forEach((btn) => {
		btn.addEventListener('click', async () => {
			btn.disabled = true;
			const json = await postAjax('idn_au_publish_draft', { draft_id: btn.dataset.id });
			if (json.success) {
				showNotice(json.data.message, 'success');
				const row = document.getElementById('draft-row-' + btn.dataset.id);
				if (row) row.remove();
			} else {
				btn.disabled = false;
				showNotice((json.data && json.data.message) || 'Gagal menerbitkan draft.', 'error');
			}
		});
	});

	document.querySelectorAll('.idn-au-del-draft').forEach((btn) => {
		btn.addEventListener('click', async () => {
			if (!confirm('Hapus draft ini?')) return;
			const json = await postAjax('idn_au_delete_draft', { draft_id: btn.dataset.id });
			if (json.success) {
				const row = document.getElementById('draft-row-' + btn.dataset.id);
				if (row) row.remove();
			}
		});
	});

	// TAB 4: Simpan Pengaturan API
	const setForm = document.getElementById('idn-au-settings-form');
	if (setForm) {
		setForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const fd = new FormData(setForm);
			fd.append('action', 'idn_au_save_settings');
			fd.append('nonce', IDN_AU.nonce);
			const res = await fetch(IDN_AU.ajaxUrl, { method: 'POST', body: fd });
			const json = await res.json();
			if (json.success) {
				showNotice(json.data.message, 'success');
			} else {
				showNotice('Gagal menyimpan pengaturan.', 'error');
			}
		});
	}
});