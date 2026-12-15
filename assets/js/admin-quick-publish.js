/* ==========================================================================
   IDNOVELAND QUICK PUBLISH PRO — PARSER METADATA GEMINI & CHAPTER PUBLISHER
   (Dengan Auto-Deteksi Nomor Chapter & Sub-judul Otomatis)
   ========================================================================== */
(function () {
	'use strict';

	if (typeof IDN_QP === 'undefined') return;

	const ajaxUrl = IDN_QP.ajaxUrl;
	const nonce = IDN_QP.nonce;

	function escHtml(str) {
		return String(str || '').replace(/[&<>"']/g, function (m) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
		});
	}

	function postAjax(action, params) {
		const fd = new URLSearchParams();
		fd.append('action', action);
		fd.append('nonce', nonce);
		Object.keys(params || {}).forEach(function (k) {
			fd.append(k, params[k] == null ? '' : String(params[k]));
		});
		return fetch(ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: fd.toString()
		}).then(function (r) {
			return r.json();
		});
	}

	/* ======================================================================
	   NAVIGASI TAB & RIWAYAT SESI
	   ====================================================================== */
	const tabs = document.querySelectorAll('.idn-qp-tab');
	const panels = document.querySelectorAll('.idn-qp-panel');
	const historyEntries = [];
	const histCountEl = document.getElementById('idn-qp-hist-count');
	const histListEl = document.getElementById('idn-qp-history-list');

	function switchMainTab(target) {
		tabs.forEach(function (t) {
			t.classList.toggle('is-active', t.dataset.qpTab === target);
		});
		panels.forEach(function (p) {
			p.classList.toggle('is-active', p.dataset.qpPanel === target);
		});
	}

	tabs.forEach(function (t) {
		t.addEventListener('click', function () {
			switchMainTab(t.dataset.qpTab);
		});
	});

	function addHistory(entry) {
		historyEntries.unshift(entry);
		if (histCountEl) histCountEl.textContent = String(historyEntries.length);
		if (!histListEl) return;

		histListEl.innerHTML = historyEntries.map(function (it) {
			return (
				'<div class="idn-qp-history-item">' +
					'<div>' +
						'<strong>' + escHtml(it.badge) + ' ' + escHtml(it.title) + '</strong>' +
						(it.sub ? ' <span class="idn-qp-muted">— ' + escHtml(it.sub) + '</span>' : '') +
						'<br><small class="idn-qp-muted">' + escHtml(it.time) + '</small>' +
					'</div>' +
					'<div class="idn-qp-btn-row">' +
						(it.url ? '<a class="button button-small" href="' + escHtml(it.url) + '" target="_blank" rel="noopener">👁️ Lihat</a>' : '') +
						(it.editUrl ? '<a class="button button-small" href="' + escHtml(it.editUrl) + '" target="_blank" rel="noopener">✏️ Edit Novel</a>' : '') +
					'</div>' +
				'</div>'
			);
		}).join('');
	}

	const clearHistBtn = document.getElementById('idn-qp-clear-hist');
	if (clearHistBtn) {
		clearHistBtn.addEventListener('click', function () {
			historyEntries.length = 0;
			if (histCountEl) histCountEl.textContent = '0';
			if (histListEl) histListEl.innerHTML = '<p class="idn-qp-muted">Belum ada novel atau chapter yang diterbitkan pada sesi ini.</p>';
		});
	}

	/* ======================================================================
	   TAB 1: PARSER METADATA GEMINI (madara-novel-metadata)
	   ====================================================================== */
	const rawMetaEl = document.getElementById('idn-qp-raw-meta');
	const parseBtn = document.getElementById('idn-qp-parse-btn');
	const parseStatusEl = document.getElementById('idn-qp-parse-status');
	const titleEl = document.getElementById('idn-qp-title');
	const altEl = document.getElementById('idn-qp-alt');
	const authorEl = document.getElementById('idn-qp-author');
	const artistEl = document.getElementById('idn-qp-artist');
	const typeEl = document.getElementById('idn-qp-type');
	const releaseEl = document.getElementById('idn-qp-release');
	const novelStatusEl = document.getElementById('idn-qp-novel-status');
	const genresEl = document.getElementById('idn-qp-genres');
	const tagsEl = document.getElementById('idn-qp-tags');
	const synopsisEl = document.getElementById('idn-qp-synopsis');
	const genreChipsEl = document.getElementById('idn-qp-genre-chips');
	const tagChipsEl = document.getElementById('idn-qp-tag-chips');
	const updateIdEl = document.getElementById('idn-qp-update-id');
	const modeBadgeEl = document.getElementById('idn-qp-mode-badge');
	const dupAlertEl = document.getElementById('idn-qp-dup-alert');
	const generateBtn = document.getElementById('idn-qp-generate-btn');
	const novelResultEl = document.getElementById('idn-qp-novel-result');

	const FIELD_PATTERNS = [
		{ key: 'title', rx: /^(judul\s*utama|judul\s*novel|judul|title|main\s*title)$/i },
		{ key: 'alternative', rx: /^(judul\s*alternatif|alternatif|alternative(\s*titles?)?|nama\s*lain|other\s*names?)$/i },
		{ key: 'author', rx: /^(pengarang(\s*\(author\))?|penulis|author(\s*\(pengarang\))?)$/i },
		{ key: 'artist', rx: /^(ilustrator(\s*\(artist\))?|artist(\s*\(ilustrator\))?)$/i },
		{ key: 'genres', rx: /^(genre|genres|kategori)$/i },
		{ key: 'tags', rx: /^(tag|tags|kata\s*kunci)$/i },
		{ key: 'type', rx: /^(tipe(\s*\(type\))?|type(\s*\(tipe\))?|jenis(\s*novel)?)$/i },
		{ key: 'release', rx: /^(tahun\s*rilis(\s*\(release\))?|rilis|release(\s*year)?|tahun)$/i },
		{ key: 'status', rx: /^(status\s*novel|status)$/i },
		{ key: 'synopsis', rx: /^(sinopsis|synopsis|summary|deskripsi|ringkasan)$/i }
	];

	function cleanMdVal(val) {
		return String(val || '')
			.replace(/^\s*[-*•]+\s+/, '')
			.replace(/^\*\*(.+)\*\*$/, '$1')
			.replace(/^__(.+)__$/, '$1')
			.trim();
	}

	function parseGeminiMetadata(rawText) {
		const lines = String(rawText || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
		const data = {
			title: '',
			alternative: '',
			author: '',
			artist: '',
			genres: '',
			tags: '',
			type: '',
			release: '',
			status: 'on-going',
			synopsis: ''
		};

		let currentKey = null;
		let matchedCount = 0;

		lines.forEach(function (line) {
			const trimmed = line.trim();
			const m = trimmed.match(/^(?:[-*•]+|\d+[.)])?\s*(?:\*\*|__)?([^:*_\n]{2,42}?)(?:\*\*|__)?\s*[:：]\s*(?:\*\*|__)?(.*)$/);
			let foundKey = null;
			let foundVal = '';

			if (m) {
				const rawLabel = m[1].replace(/[*_`]/g, '').trim();
				for (let i = 0; i < FIELD_PATTERNS.length; i++) {
					if (FIELD_PATTERNS[i].rx.test(rawLabel)) {
						foundKey = FIELD_PATTERNS[i].key;
						foundVal = m[2].trim();
						break;
					}
				}
			}

			if (foundKey) {
				currentKey = foundKey;
				matchedCount++;
				if (foundKey === 'synopsis') {
					data.synopsis = foundVal ? cleanMdVal(foundVal) : '';
				} else {
					data[foundKey] = cleanMdVal(foundVal);
				}
			} else if (currentKey === 'synopsis') {
				if (trimmed === '') {
					if (data.synopsis && !data.synopsis.endsWith('\n\n')) {
						data.synopsis += '\n\n';
					}
				} else {
					const cleanLine = trimmed.replace(/^[-*•]\s+/, '');
					if (!data.synopsis) {
						data.synopsis = cleanLine;
					} else if (data.synopsis.endsWith('\n\n')) {
						data.synopsis += cleanLine;
					} else {
						data.synopsis += '\n\n' + cleanLine;
					}
				}
			} else if (currentKey && trimmed !== '' && (currentKey === 'alternative' || currentKey === 'tags' || currentKey === 'genres')) {
				const sep = currentKey === 'alternative' ? ' ; ' : ', ';
				data[currentKey] = data[currentKey] ? (data[currentKey] + sep + cleanMdVal(trimmed)) : cleanMdVal(trimmed);
			}
		});

		if (/^(-|—|n\/a|none|tidak ada|tidak diketahui)$/i.test(data.artist)) {
			data.artist = '';
		}

		const yearMatch = data.release.match(/\b(19|20)\d{2}\b/);
		if (yearMatch) {
			data.release = yearMatch[0];
		}

		const stLower = data.status.toLowerCase();
		if (/complete|tamat|end|finish/.test(stLower)) {
			data.status = 'end';
		} else if (/hiatus|hold/.test(stLower)) {
			data.status = 'on-hold';
		} else if (/cancel|drop/.test(stLower)) {
			data.status = 'canceled';
		} else {
			data.status = 'on-going';
		}

		data.synopsis = data.synopsis.trim();
		return { data: data, matchedCount: matchedCount };
	}

	function renderChips(inputEl, containerEl) {
		if (!inputEl || !containerEl) return;
		const items = inputEl.value
			.split(/[,;]+/)
			.map(function (s) { return s.trim(); })
			.filter(Boolean);

		containerEl.innerHTML = items.map(function (item, idx) {
			return '<span class="idn-qp-chip">' + escHtml(item) + ' <button type="button" data-rm-idx="' + idx + '" title="Hapus">×</button></span>';
		}).join('');

		containerEl.querySelectorAll('button[data-rm-idx]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const rmIdx = parseInt(btn.dataset.rmIdx, 10);
				const next = items.filter(function (_, i) { return i !== rmIdx; });
				inputEl.value = next.join(', ');
				renderChips(inputEl, containerEl);
			});
		});
	}

	if (genresEl) genresEl.addEventListener('input', function () { renderChips(genresEl, genreChipsEl); });
	if (tagsEl) tagsEl.addEventListener('input', function () { renderChips(tagsEl, tagChipsEl); });

	function applyParsedMetadata(showMessage) {
		const raw = rawMetaEl ? rawMetaEl.value.trim() : '';
		if (!raw) return;

		const res = parseGeminiMetadata(raw);
		if (res.matchedCount === 0) {
			if (showMessage && parseStatusEl) {
				parseStatusEl.style.color = '#dc2626';
				parseStatusEl.textContent = 'Format label metadata tidak dikenali. Pastikan memakai format Judul Utama:, Genre:, dll.';
			}
			return;
		}

		const d = res.data;
		titleEl.value = d.title;
		altEl.value = d.alternative;
		authorEl.value = d.author;
		artistEl.value = d.artist;
		typeEl.value = d.type;
		releaseEl.value = d.release;
		novelStatusEl.value = d.status;
		genresEl.value = d.genres;
		tagsEl.value = d.tags;
		synopsisEl.value = d.synopsis;

		renderChips(genresEl, genreChipsEl);
		renderChips(tagsEl, tagChipsEl);
		resetUpdateMode();
		checkDuplicateTitle(d.title);

		if (parseStatusEl) {
			parseStatusEl.style.color = '#059669';
			parseStatusEl.textContent = '✓ ' + res.matchedCount + ' bidang metadata berhasil diekstrak!';
		}
	}

	if (parseBtn) {
		parseBtn.addEventListener('click', function () {
			applyParsedMetadata(true);
		});
	}

	if (rawMetaEl) {
		rawMetaEl.addEventListener('paste', function () {
			setTimeout(function () {
				applyParsedMetadata(true);
			}, 40);
		});
	}

	const sampleMetaBtn = document.getElementById('idn-qp-sample-meta');
	if (sampleMetaBtn) {
		sampleMetaBtn.addEventListener('click', function () {
			rawMetaEl.value = [
				'- **Judul Utama**: Chronicles of the Forgotten Swordmaster',
				'- **Judul Alternatif**: 忘れられた剣聖の年代記, Wasurerareta Kensei no Nendaiki',
				'- **Pengarang (Author)**: Sato Ren',
				'- **Ilustrator (Artist)**: -',
				'- **Genre**: Action, Adventure, Fantasy, Isekai',
				'- **Tag**: Sword and Magic, Academy, Calm Protagonist, Hidden Abilities, Aristocracy, Reincarnation',
				'- **Tipe (Type)**: Japanese Novel',
				'- **Tahun Rilis (Release)**: 2025',
				'- **Status Novel**: Ongoing',
				'- **Sinopsis**: Setelah ribuan tahun tertidur dalam segel kuno, seorang pendekar pedang legendaris terbangun di tubuh putra bungsu bangsawan terpinggirkan.\n\nDengan ilmu pedang era lampau yang kini dianggap punah, ia harus menavigasi intrik akademi sihir dan ancaman iblis yang mulai bangkit kembali.'
			].join('\n');
			applyParsedMetadata(true);
		});
	}

	const clearMetaBtn = document.getElementById('idn-qp-clear-meta');
	if (clearMetaBtn) {
		clearMetaBtn.addEventListener('click', function () {
			rawMetaEl.value = '';
			document.getElementById('idn-qp-novel-form').reset();
			genreChipsEl.innerHTML = '';
			tagChipsEl.innerHTML = '';
			parseStatusEl.textContent = '';
			dupAlertEl.style.display = 'none';
			novelResultEl.style.display = 'none';
			resetUpdateMode();
		});
	}

	function setUpdateMode(id, title) {
		updateIdEl.value = String(id);
		modeBadgeEl.textContent = 'Mode: Update Novel #' + id;
		modeBadgeEl.classList.add('is-update');
		generateBtn.textContent = '💾 Perbarui Metadata Novel #' + id;
		dupAlertEl.innerHTML =
			'<strong>Mode Update Aktif:</strong> Akan memperbarui metadata <em>' + escHtml(title) + '</em> tanpa membuat duplikat. ' +
			'<button type="button" class="button button-small" id="idn-qp-cancel-upd">Batal &amp; Buat Novel Baru</button>';
		dupAlertEl.style.display = 'block';
		const cBtn = document.getElementById('idn-qp-cancel-upd');
		if (cBtn) cBtn.addEventListener('click', resetUpdateMode);
	}

	function resetUpdateMode() {
		updateIdEl.value = '0';
		modeBadgeEl.textContent = 'Mode: Novel Baru';
		modeBadgeEl.classList.remove('is-update');
		generateBtn.textContent = '🚀 Generate Judul Novel';
	}

	let dupTimer = null;
	function checkDuplicateTitle(val) {
		const q = String(val || '').trim();
		if (q.length < 3) {
			dupAlertEl.style.display = 'none';
			return;
		}
		postAjax('idn_qp_check_novel', { title: q }).then(function (res) {
			if (!res || !res.success || !res.data || !res.data.matches.length) {
				if (parseInt(updateIdEl.value, 10) === 0) {
					dupAlertEl.style.display = 'none';
				}
				return;
			}
			const rowsHtml = res.data.matches.map(function (m) {
				return (
					'<div class="idn-qp-alert-item">' +
						'<span><strong>' + escHtml(m.title) + '</strong> (' + escHtml(m.status) + ')' + (m.exact ? ' — <em>Judul Persis Sama!</em>' : '') + '</span>' +
						'<span class="idn-qp-btn-row">' +
							'<button type="button" class="button button-small idn-qp-use-update" data-id="' + m.id + '" data-title="' + escHtml(m.title) + '">Update Metadata Novel Ini</button>' +
							'<button type="button" class="button button-small idn-qp-jump-ch" data-id="' + m.id + '">⚡ Tambah Chapter</button>' +
						'</span>' +
					'</div>'
				);
			}).join('');

			dupAlertEl.innerHTML = '<strong>⚠️ Ditemukan judul serupa di katalog Idnoveland:</strong>' + rowsHtml;
			dupAlertEl.style.display = 'block';

			dupAlertEl.querySelectorAll('.idn-qp-use-update').forEach(function (b) {
				b.addEventListener('click', function () {
					setUpdateMode(parseInt(b.dataset.id, 10), b.dataset.title);
				});
			});
			dupAlertEl.querySelectorAll('.idn-qp-jump-ch').forEach(function (b) {
				b.addEventListener('click', function () {
					jumpToChapterTab(parseInt(b.dataset.id, 10));
				});
			});
		}).catch(function () {});
	}

	if (titleEl) {
		titleEl.addEventListener('input', function () {
			clearTimeout(dupTimer);
			dupTimer = setTimeout(function () {
				checkDuplicateTitle(titleEl.value);
			}, 450);
		});
	}

	/* ======================================================================
	   COVER UPLOADER (WP MEDIA LIBRARY + URL PREVIEW)
	   ====================================================================== */
	const coverIdEl = document.getElementById('idn-qp-cover-id');
	const coverUrlEl = document.getElementById('idn-qp-cover-url');
	const coverPreviewEl = document.getElementById('idn-qp-cover-preview');
	const pickMediaBtn = document.getElementById('idn-qp-pick-media');
	const clearCoverBtn = document.getElementById('idn-qp-clear-cover');
	let mediaFrame = null;

	function setCoverPreview(imgUrl) {
		if (imgUrl) {
			coverPreviewEl.innerHTML = '<img src="' + escHtml(imgUrl) + '" alt="Cover">';
			clearCoverBtn.style.display = 'inline-block';
		} else {
			coverPreviewEl.innerHTML = '<span>Belum ada cover</span>';
			clearCoverBtn.style.display = 'none';
		}
	}

	if (pickMediaBtn) {
		pickMediaBtn.addEventListener('click', function () {
			if (typeof wp === 'undefined' || !wp.media) {
				alert('Media Library WordPress tidak tersedia.');
				return;
			}
			if (!mediaFrame) {
				mediaFrame = wp.media({
					title: 'Pilih Sampul Novel',
					button: { text: 'Gunakan sebagai Cover' },
					multiple: false,
					library: { type: 'image' }
				});
				mediaFrame.on('select', function () {
					const att = mediaFrame.state().get('selection').first().toJSON();
					coverIdEl.value = String(att.id || 0);
					coverUrlEl.value = '';
					setCoverPreview(att.url || '');
				});
			}
			mediaFrame.open();
		});
	}

	if (coverUrlEl) {
		coverUrlEl.addEventListener('input', function () {
			const u = coverUrlEl.value.trim();
			if (u) {
				coverIdEl.value = '0';
				setCoverPreview(u);
			} else if (parseInt(coverIdEl.value, 10) === 0) {
				setCoverPreview('');
			}
		});
	}

	if (clearCoverBtn) {
		clearCoverBtn.addEventListener('click', function () {
			coverIdEl.value = '0';
			coverUrlEl.value = '';
			setCoverPreview('');
		});
	}

	// Submit Generate / Update Novel
	const novelForm = document.getElementById('idn-qp-novel-form');
	if (novelForm) {
		novelForm.addEventListener('submit', function (e) {
			e.preventDefault();
			const title = titleEl.value.trim();
			if (!title) {
				alert('Judul Utama wajib diisi.');
				titleEl.focus();
				return;
			}

			generateBtn.disabled = true;
			const origLabel = generateBtn.textContent;
			generateBtn.textContent = '⏳ Menyimpan ke Database...';
			novelResultEl.style.display = 'none';

			postAjax('idn_qp_save_novel', {
				update_post_id: updateIdEl.value,
				title: title,
				alternative: altEl.value.trim(),
				author: authorEl.value.trim(),
				artist: artistEl.value.trim(),
				genres: genresEl.value.trim(),
				tags: tagsEl.value.trim(),
				novel_type: typeEl.value.trim(),
				release: releaseEl.value.trim(),
				novel_status: novelStatusEl.value,
				post_status: document.getElementById('idn-qp-post-status').value,
				synopsis: synopsisEl.value.trim(),
				cover_id: coverIdEl.value,
				cover_url: coverUrlEl.value.trim()
			}).then(function (res) {
				if (!res || !res.success || !res.data) {
					novelResultEl.className = 'idn-qp-result-box is-error';
					novelResultEl.innerHTML = '<strong>Gagal:</strong> ' + escHtml((res && res.data && res.data.message) || 'Terjadi kesalahan.');
					novelResultEl.style.display = 'block';
					return;
				}

				const d = res.data;
				addOrSelectNovelInDropdown(d.post_id, d.title);

				novelResultEl.className = 'idn-qp-result-box';
				novelResultEl.innerHTML =
					'<strong>✅ ' + escHtml(d.message) + '</strong><br>' +
					'<span>Judul: <strong>' + escHtml(d.title) + '</strong> • ' + d.genreCount + ' Genre • ' + d.tagCount + ' Tag' +
					(d.coverNote ? ' • ' + escHtml(d.coverNote) : '') + '</span>' +
					'<div class="idn-qp-result-actions">' +
						'<button type="button" class="button button-primary" id="idn-qp-go-add-ch">⚡ Langsung Tambah Chapter ke Novel Ini →</button>' +
						'<a class="button" href="' + escHtml(d.url) + '" target="_blank" rel="noopener">👁️ Lihat Halaman Novel</a>' +
						'<a class="button" href="' + escHtml(d.editUrl) + '" target="_blank" rel="noopener">✏️ Buka Editor WP</a>' +
					'</div>';
				novelResultEl.style.display = 'block';

				document.getElementById('idn-qp-go-add-ch').addEventListener('click', function () {
					jumpToChapterTab(d.post_id);
				});

				addHistory({
					badge: d.isUpdate ? '🔄 Update Novel' : '📚 Novel Baru',
					title: d.title,
					sub: d.genreCount + ' Genre, ' + d.tagCount + ' Tag',
					url: d.url,
					editUrl: d.editUrl,
					time: new Date().toLocaleTimeString('id-ID')
				});
			}).catch(function () {
				novelResultEl.className = 'idn-qp-result-box is-error';
				novelResultEl.innerHTML = '<strong>Gagal:</strong> Koneksi ke server terputus.';
				novelResultEl.style.display = 'block';
			}).finally(function () {
				generateBtn.disabled = false;
				generateBtn.textContent = origLabel;
			});
		});
	}

	/* ======================================================================
	   MESIN PINTAR PARSER NOMOR CHAPTER & SUB-JUDUL OTOMATIS
	   (Mendukung format 1-baris, 2-baris, tanda baca, kurung, angka saja)
	   ====================================================================== */
	let currentNovelPrefix = 'Chapter';

	function stripLineMarkdown(line) {
		return String(line || '')
			.trim()
			.replace(/^#{1,6}\s+/, '')
			.replace(/\s+#{1,6}$/, '')
			.replace(/^\*{1,3}(.+?)\*{1,3}$/, '$1')
			.replace(/^_{1,2}(.+?)_{1,2}$/, '$1')
			.trim();
	}

	function cleanSubtitleText(raw) {
		return stripLineMarkdown(raw)
			.replace(/^[:：\-–—|•·]+\s*/, '')
			.replace(/\s*[:：\-–—|]+$/, '')
			.trim();
	}

	function normalizeChapterNumberToken(numStr) {
		const s = String(numStr || '').trim();
		if (s.indexOf('.') !== -1) {
			const parts = s.split('.');
			return String(parseInt(parts[0], 10)) + '.' + parts[1];
		}
		const n = parseInt(s, 10);
		return isNaN(n) ? s : String(n);
	}

	function normalizeChapterLabel(rawLabel, fallbackPrefix) {
		let s = stripLineMarkdown(rawLabel).replace(/\s+/g, ' ').trim();
		const m = s.match(/^(Chapter|Bab|Ch\.?|Chap\.?|Episode|Ep\.?|Prolog(?:ue)?|Epilog(?:ue)?|Interlude|Side\s*Story|Extra|Bonus)(?:\s*#?\s*(\d+(?:\.\d+)?))?(.*)$/i);
		if (!m) return s;

		let kw = m[1].toLowerCase().replace(/\./g, '').trim();
		let niceKw = fallbackPrefix || 'Chapter';
		if (kw === 'chapter' || kw === 'ch' || kw === 'chap') niceKw = 'Chapter';
		else if (kw === 'bab') niceKw = 'Bab';
		else if (kw === 'episode' || kw === 'ep') niceKw = 'Episode';
		else if (kw === 'prolog') niceKw = 'Prolog';
		else if (kw === 'prologue') niceKw = 'Prologue';
		else if (kw === 'epilog') niceKw = 'Epilog';
		else if (kw === 'epilogue') niceKw = 'Epilogue';
		else if (kw === 'interlude') niceKw = 'Interlude';
		else if (/^side\s*story$/.test(kw)) niceKw = 'Side Story';
		else if (kw === 'extra') niceKw = 'Extra';
		else if (kw === 'bonus') niceKw = 'Bonus';

		const numPart = m[2] ? ' ' + normalizeChapterNumberToken(m[2]) : '';
		const tailPart = m[3] ? ' ' + m[3].trim() : '';
		return (niceKw + numPart + tailPart).replace(/\s+/g, ' ').trim();
	}

	function parseChapterHeaderLine(rawLine, defaultPrefix) {
		const prefix = defaultPrefix || currentNovelPrefix || 'Chapter';
		const rawTrim = String(rawLine || '').trim();
		if (!rawTrim || rawTrim.length > 160) {
			return { matched: false };
		}

		const cleaned = stripLineMarkdown(rawTrim);
		if (!cleaned) return { matched: false };

		// 1. Keyword + nomor (opsional untuk Prolog/Epilog) + pemisah eksplisit (: - — | .) + Sub-judul
		let m = cleaned.match(/^((?:Chapter|Bab|Ch\.?|Chap\.?|Episode|Ep\.?|Prolog(?:ue)?|Epilog(?:ue)?|Interlude|Side\s*Story|Extra|Bonus)(?:\s*#?\s*\d+(?:\.\d+)?)?(?:\s*(?:\(\d+\)|(?:Part|Bagian)\s*\d+))?)\s*(?:[:：\-–—|]|\.\s+)\s*(.+)$/i);
		if (m) {
			return {
				matched: true,
				name: normalizeChapterLabel(m[1], prefix),
				ext: cleanSubtitleText(m[2])
			};
		}

		// 2. Keyword + nomor + Sub-judul di dalam kurung: Chapter 27 (Judul) / Bab 27 [Judul] / 「Judul」
		m = cleaned.match(/^((?:Chapter|Bab|Ch\.?|Chap\.?|Episode|Ep\.?|Prolog(?:ue)?|Epilog(?:ue)?|Interlude|Side\s*Story|Extra|Bonus)(?:\s*#?\s*\d+(?:\.\d+)?)?)\s*[\(\[「『【]\s*([^)\]」』】]+?)\s*[\)\]」』】]$/i);
		if (m) {
			const inside = cleanSubtitleText(m[2]);
			if (!/^(?:\d+|(?:Part|Bagian)\s*\d+)$/i.test(inside)) {
				return {
					matched: true,
					name: normalizeChapterLabel(m[1], prefix),
					ext: inside
				};
			}
		}

		// 3. Keyword + nomor + spasi + Sub-judul (tanpa tanda baca pemisah): "Chapter 27 Pertemuan di Akademi"
		m = cleaned.match(/^((?:Chapter|Bab|Ch\.?|Chap\.?|Episode|Ep\.?)\s*#?\s*\d+(?:\.\d+)?)\s+([^\d\-–—:|].+)$/i);
		if (m) {
			const rest = cleanSubtitleText(m[2]);
			if (/^(?:Part|Bagian)\s*\d+$/i.test(rest)) {
				return {
					matched: true,
					name: normalizeChapterLabel(m[1] + ' ' + rest, prefix),
					ext: ''
				};
			}
			return {
				matched: true,
				name: normalizeChapterLabel(m[1], prefix),
				ext: rest
			};
		}

		// 4. Baris nomor chapter saja tanpa sub-judul: "Chapter 27", "Bab 27", "Prolog"
		m = cleaned.match(/^((?:Chapter|Bab|Ch\.?|Chap\.?|Episode|Ep\.?)\s*#?\s*\d+(?:\.\d+)?(?:\s*(?:\(\d+\)|(?:Part|Bagian)\s*\d+))?|(?:Prolog(?:ue)?|Epilog(?:ue)?|Interlude|Side\s*Story|Extra|Bonus)(?:\s*\d+(?:\.\d+)?)?)$/i);
		if (m) {
			return {
				matched: true,
				name: normalizeChapterLabel(m[1], prefix),
				ext: ''
			};
		}

		// 5. Format angka saja di awal + pemisah + Sub-judul: "27. Pertemuan di Akademi" / "027 - Pertemuan" / "#27: Pertemuan"
		m = cleaned.match(/^#?(\d{1,4}(?:\.\d+)?)\s*(?:[:：\-–—|]|\.\s+)\s*(.+)$/);
		if (m) {
			const numVal = parseFloat(m[1]);
			const extVal = cleanSubtitleText(m[2]);
			// Hindari salah deteksi tahun (1900-2100) atau kalimat prosa panjang
			if (extVal.length >= 2 && extVal.length <= 105 && !/^["'“”‘’「『]/.test(extVal) && !(numVal >= 1900 && numVal <= 2100)) {
				return {
					matched: true,
					name: prefix + ' ' + normalizeChapterNumberToken(m[1]),
					ext: extVal
				};
			}
		}

		return { matched: false };
	}

	function looksLikeSecondLineSubtitle(rawLine, hasMoreContentAfter) {
		const rawTrim = String(rawLine || '').trim();
		if (!rawTrim || rawTrim.length > 130) return false;
		if (/^(\*{3,}|-{3,}|_{3,})$/.test(rawTrim)) return false;

		const isExplicitStyled = /^#{1,6}\s+/.test(rawTrim) || /^\*\*.+\*\*$/.test(rawTrim);
		const plain = stripLineMarkdown(rawTrim);
		if (plain.length < 2 || plain.length > 105) return false;
		if (/^["'“”‘’「『—–-]/.test(plain)) return false;
		if (parseChapterHeaderLine(rawTrim).matched) return false;

		if (isExplicitStyled) return true;
		if (!hasMoreContentAfter) return false;

		// Jika baris polos tidak berakhiran titik kalimat biasa (kecuali elipsis "...") dan relatif ringkas
		const endsWithSentencePeriod = /\.$/.test(plain) && !/\.{2,}$/.test(plain);
		return !endsWithSentencePeriod && plain.length <= 85;
	}

	function extractHeaderFromBody(rawText, defaultPrefix) {
		const lines = String(rawText || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');

		let firstIdx = -1;
		for (let i = 0; i < lines.length; i++) {
			if (lines[i].trim() !== '') {
				firstIdx = i;
				break;
			}
		}
		if (firstIdx === -1) return null;

		const parsed = parseChapterHeaderLine(lines[firstIdx], defaultPrefix);
		if (!parsed.matched) return null;

		let name = parsed.name;
		let ext = parsed.ext || '';
		let consumeUntil = firstIdx + 1;

		// Jika baris 1 hanya berisi nomor chapter (tanpa sub-judul), cek baris berikutnya untuk format 2-baris
		if (!ext) {
			let secondIdx = -1;
			let blankCount = 0;
			for (let j = firstIdx + 1; j < lines.length; j++) {
				if (lines[j].trim() === '') {
					blankCount++;
					if (blankCount > 1) break;
				} else {
					secondIdx = j;
					break;
				}
			}

			if (secondIdx !== -1) {
				let hasMore = false;
				for (let k = secondIdx + 1; k < lines.length; k++) {
					if (lines[k].trim() !== '') {
						hasMore = true;
						break;
					}
				}
				if (looksLikeSecondLineSubtitle(lines[secondIdx], hasMore)) {
					ext = cleanSubtitleText(lines[secondIdx]);
					consumeUntil = secondIdx + 1;
				}
			}
		}

		// Lewati baris kosong tepat setelah header agar isi chapter langsung rapi di baris pertama
		while (consumeUntil < lines.length && lines[consumeUntil].trim() === '') {
			consumeUntil++;
		}

		const remainingBody = lines.slice(consumeUntil).join('\n');
		return {
			name: name,
			ext: ext,
			body: remainingBody
		};
	}

	/* ======================================================================
	   TAB 2: PEMILIH NOVEL, INFO CHAPTER TERAKHIR & VOLUME
	   ====================================================================== */
	const novelSearchEl = document.getElementById('idn-qp-novel-search');
	const novelSelectEl = document.getElementById('idn-qp-novel-select');
	const novelMetaBarEl = document.getElementById('idn-qp-novel-meta-bar');
	const volRowEl = document.getElementById('idn-qp-vol-row');
	const volSelectEl = document.getElementById('idn-qp-volume-select');
	const newVolNameEl = document.getElementById('idn-qp-new-vol-name');
	const addVolBtn = document.getElementById('idn-qp-add-vol-btn');
	const chNameEl = document.getElementById('idn-qp-ch-name');
	const chExtEl = document.getElementById('idn-qp-ch-ext');
	const chSlugEl = document.getElementById('idn-qp-ch-slug');
	const chContentEl = document.getElementById('idn-qp-ch-content');
	const chPreviewEl = document.getElementById('idn-qp-ch-preview');
	const wordStatsEl = document.getElementById('idn-qp-word-stats');
	const autoParseTitleEl = document.getElementById('idn-qp-auto-parse-title');
	const stripTitleLineEl = document.getElementById('idn-qp-strip-title-line');
	const detectTitleBtn = document.getElementById('idn-qp-detect-title-btn');
	const detectBarEl = document.getElementById('idn-qp-autodetect-bar');

	let lastUndoSnapshot = null;

	function showDetectBar(html, isWarn, allowUndo) {
		if (!detectBarEl) return;
		detectBarEl.className = 'idn-qp-detect-bar' + (isWarn ? ' is-warn' : '');
		detectBarEl.innerHTML =
			'<span>' + html + '</span>' +
			'<span class="idn-qp-btn-row">' +
				(allowUndo ? '<button type="button" class="button button-small" id="idn-qp-undo-detect">↩️ Urungkan</button>' : '') +
				'<button type="button" class="button button-small" id="idn-qp-hide-detect">✕</button>' +
			'</span>';
		detectBarEl.style.display = 'flex';

		const undoBtn = document.getElementById('idn-qp-undo-detect');
		if (undoBtn && lastUndoSnapshot) {
			undoBtn.addEventListener('click', function () {
				chNameEl.value = lastUndoSnapshot.name;
				chExtEl.value = lastUndoSnapshot.ext;
				chContentEl.value = lastUndoSnapshot.content;
				lastUndoSnapshot = null;
				detectBarEl.style.display = 'none';
				updateWordStats();
			});
		}
		const hideBtn = document.getElementById('idn-qp-hide-detect');
		if (hideBtn) {
			hideBtn.addEventListener('click', function () {
				detectBarEl.style.display = 'none';
			});
		}
	}

	function runAutoDetectOnBody(isManualClick) {
		if (!chContentEl) return;
		if (!isManualClick && autoParseTitleEl && !autoParseTitleEl.checked) return;

		const raw = chContentEl.value;
		if (!raw.trim()) {
			if (isManualClick) showDetectBar('Isi teks chapter masih kosong.', true, false);
			return;
		}

		const extracted = extractHeaderFromBody(raw, currentNovelPrefix);
		if (!extracted) {
			if (isManualClick) {
				showDetectBar('Baris awal tidak cocok dengan pola nomor chapter (contoh: <code>Chapter 27: Judul</code> atau <code>Bab 27 - Judul</code>).', true, false);
			}
			return;
		}

		lastUndoSnapshot = {
			name: chNameEl.value,
			ext: chExtEl.value,
			content: raw
		};

		chNameEl.value = extracted.name;
		chExtEl.value = extracted.ext;
		chSlugEl.value = '';

		const shouldStrip = !stripTitleLineEl || stripTitleLineEl.checked;
		if (shouldStrip) {
			chContentEl.value = extracted.body;
		}

		updateWordStats();

		const infoHtml = extracted.ext
			? '✨ Terdeteksi otomatis: <strong>' + escHtml(extracted.name) + '</strong> • Sub-judul: <strong>' + escHtml(extracted.ext) + '</strong>' + (shouldStrip ? ' <em>(baris judul dibersihkan dari isi)</em>' : '')
			: '✨ Terdeteksi nomor chapter: <strong>' + escHtml(extracted.name) + '</strong> <em>(tanpa sub-judul)</em>';
		showDetectBar(infoHtml, false, true);
	}

	function runAutoSplitOnNameInput(fromPaste) {
		if (!chNameEl) return;
		if (autoParseTitleEl && !autoParseTitleEl.checked) return;
		const val = chNameEl.value.trim();
		if (!val) return;

		const parsed = parseChapterHeaderLine(val, currentNovelPrefix);
		if (parsed.matched && parsed.ext) {
			// Saat blur, hanya timpa sub-judul jika masih kosong atau berasal dari aksi paste
			if (fromPaste || !chExtEl.value.trim()) {
				lastUndoSnapshot = {
					name: chNameEl.value,
					ext: chExtEl.value,
					content: chContentEl.value
				};
				chNameEl.value = parsed.name;
				chExtEl.value = parsed.ext;
				chSlugEl.value = '';
				showDetectBar('✨ Dipisah otomatis dari Nama Chapter → <strong>' + escHtml(parsed.name) + '</strong> | Sub-judul: <strong>' + escHtml(parsed.ext) + '</strong>', false, true);
			}
		}
	}

	if (chNameEl) {
		chNameEl.addEventListener('paste', function () {
			setTimeout(function () { runAutoSplitOnNameInput(true); }, 30);
		});
		chNameEl.addEventListener('blur', function () {
			runAutoSplitOnNameInput(false);
		});
	}

	if (detectTitleBtn) {
		detectTitleBtn.addEventListener('click', function () {
			runAutoDetectOnBody(true);
		});
	}

	function addOrSelectNovelInDropdown(id, title) {
		if (!novelSelectEl) return;
		let opt = novelSelectEl.querySelector('option[value="' + id + '"]');
		if (!opt) {
			opt = document.createElement('option');
			opt.value = String(id);
			opt.textContent = title;
			opt.dataset.title = title.toLowerCase();
			novelSelectEl.insertBefore(opt, novelSelectEl.children[1] || null);
		} else {
			opt.textContent = title;
			opt.dataset.title = title.toLowerCase();
		}
	}

	function jumpToChapterTab(postId) {
		switchMainTab('chapter');
		if (novelSearchEl) novelSearchEl.value = '';
		filterNovelOptions('');
		novelSelectEl.value = String(postId);
		loadSelectedNovelInfo(postId, true);
		setTimeout(function () {
			if (chContentEl) chContentEl.focus();
		}, 200);
	}

	function filterNovelOptions(kw) {
		const lower = String(kw || '').trim().toLowerCase();
		Array.from(novelSelectEl.options).forEach(function (opt, idx) {
			if (idx === 0) return;
			const t = opt.dataset.title || opt.textContent.toLowerCase();
			opt.hidden = lower !== '' && t.indexOf(lower) === -1;
		});
	}

	if (novelSearchEl) {
		novelSearchEl.addEventListener('input', function () {
			filterNovelOptions(novelSearchEl.value);
		});
	}

	function loadSelectedNovelInfo(postId, fillNextName) {
		const pid = parseInt(postId, 10);
		if (!pid) {
			novelMetaBarEl.innerHTML = '<span class="idn-qp-muted">Pilih novel di sebelah kiri untuk melihat chapter terakhir &amp; saran nomor chapter berikutnya.</span>';
			volRowEl.style.display = 'none';
			currentNovelPrefix = 'Chapter';
			return;
		}

		novelMetaBarEl.innerHTML = '<span class="idn-qp-muted">Memuat data chapter novel...</span>';
		postAjax('idn_qp_novel_info', { post_id: pid }).then(function (res) {
			if (!res || !res.success || !res.data) {
				novelMetaBarEl.innerHTML = '<span style="color:#dc2626;">Gagal memuat info novel.</span>';
				return;
			}
			const d = res.data;

			// Deteksi prefiks bawaan novel (mis. "Bab" vs "Chapter") agar konsisten saat parsing angka saja
			const prefMatch = String(d.nextSuggest || '').match(/^(Bab|Chapter|Episode)/i);
			currentNovelPrefix = prefMatch ? (prefMatch[1].charAt(0).toUpperCase() + prefMatch[1].slice(1).toLowerCase()) : 'Chapter';

			const recentHtml = d.recent.length
				? '<div class="idn-qp-recent-list">' + d.recent.map(function (c) {
					return '<a class="idn-qp-recent-pill" href="' + escHtml(c.url) + '" target="_blank" rel="noopener">' + escHtml(c.name) + (c.ext ? ': ' + escHtml(c.ext) : '') + '</a>';
				}).join('') + '</div>'
				: '<div class="idn-qp-muted" style="margin-top:4px;">Belum ada chapter — siap mulai dari Chapter 1!</div>';

			novelMetaBarEl.innerHTML =
				'<div><strong>Total: ' + d.totalChapters + ' Chapter</strong> • Saran Berikutnya: <strong style="color:#1d4ed8;">' + escHtml(d.nextSuggest) + '</strong> ' +
				'(<a href="' + escHtml(d.novelUrl) + '" target="_blank" rel="noopener">Lihat Novel</a> • <a href="' + escHtml(d.editUrl) + '" target="_blank" rel="noopener">Edit</a>)</div>' +
				recentHtml;

			if (fillNextName && chNameEl) {
				chNameEl.value = d.nextSuggest;
				chSlugEl.value = '';
			}

			volSelectEl.innerHTML = '<option value="0">Tanpa Volume</option>' + d.volumes.map(function (v) {
				return '<option value="' + v.id + '">' + escHtml(v.name) + '</option>';
			}).join('');
			volRowEl.style.display = 'flex';
		});
	}

	if (novelSelectEl) {
		novelSelectEl.addEventListener('change', function () {
			loadSelectedNovelInfo(novelSelectEl.value, true);
		});
	}

	if (addVolBtn) {
		addVolBtn.addEventListener('click', function () {
			const pid = parseInt(novelSelectEl.value, 10);
			const vName = newVolNameEl.value.trim();
			if (!pid || !vName) {
				alert('Pilih novel dan masukkan nama volume terlebih dahulu.');
				return;
			}
			addVolBtn.disabled = true;
			postAjax('idn_qp_create_volume', { post_id: pid, volume_name: vName }).then(function (res) {
				if (res && res.success && res.data) {
					const opt = document.createElement('option');
					opt.value = String(res.data.id);
					opt.textContent = res.data.name;
					volSelectEl.appendChild(opt);
					volSelectEl.value = String(res.data.id);
					newVolNameEl.value = '';
				} else {
					alert((res && res.data && res.data.message) || 'Gagal menambah volume.');
				}
			}).finally(function () {
				addVolBtn.disabled = false;
			});
		});
	}

	/* ======================================================================
	   SUB-TAB SINGLE VS BULK + HELPER EDITOR CHAPTER
	   ====================================================================== */
	const subTabs = document.querySelectorAll('.idn-qp-subtab');
	const singleWrap = document.getElementById('idn-qp-mode-single');
	const bulkWrap = document.getElementById('idn-qp-mode-bulk');

	subTabs.forEach(function (st) {
		st.addEventListener('click', function () {
			subTabs.forEach(function (x) { x.classList.remove('is-active'); });
			st.classList.add('is-active');
			const isSingle = st.dataset.chMode === 'single';
			singleWrap.style.display = isSingle ? 'block' : 'none';
			bulkWrap.style.display = isSingle ? 'none' : 'block';
		});
	});

	function incrementChapterLabel(label) {
		const str = String(label || '').trim();
		const m = str.match(/^(.*?)(\d+(?:\.\d+)?)(.*)$/);
		if (m) {
			const nextNum = Math.floor(parseFloat(m[2])) + 1;
			return (m[1] + nextNum + m[3]).trim();
		}
		return str ? str + ' +1' : 'Chapter 1';
	}

	function updateWordStats() {
		if (!chContentEl || !wordStatsEl) return;
		const txt = chContentEl.value.trim();
		const words = txt ? txt.split(/\s+/).length : 0;
		const paras = txt ? txt.split(/\n+/).filter(function (l) { return l.trim() !== ''; }).length : 0;
		const mins = words ? Math.max(1, Math.round(words / 220)) : 0;
		wordStatsEl.textContent = words.toLocaleString('id-ID') + ' kata • ' + paras + ' paragraf • ± ' + mins + ' menit baca';
	}

	if (chContentEl) {
		chContentEl.addEventListener('input', updateWordStats);
		chContentEl.addEventListener('paste', function () {
			setTimeout(function () {
				runAutoDetectOnBody(false);
				updateWordStats();
			}, 40);
		});
		chContentEl.addEventListener('keydown', function (e) {
			if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
				e.preventDefault();
				document.getElementById('idn-qp-single-ch-form').requestSubmit();
			}
		});
	}

	const cleanTextBtn = document.getElementById('idn-qp-clean-text');
	if (cleanTextBtn) {
		cleanTextBtn.addEventListener('click', function () {
			if (!chContentEl) return;
			chContentEl.value = chContentEl.value
				.replace(/\r\n/g, '\n')
				.replace(/[ \t]+\n/g, '\n')
				.replace(/\n{3,}/g, '\n\n')
				.trim();
			updateWordStats();
		});
	}

	function simpleMdPreview(raw, mdOn, singleLine) {
		const lines = String(raw || '').replace(/\r\n/g, '\n').split('\n');
		const out = [];
		let buf = [];
		const inline = function (s) {
			let h = escHtml(s);
			if (!mdOn) return h;
			return h
				.replace(/\*\*\*(.+?)\*\*\*/g, '<strong><em>$1</em></strong>')
				.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
				.replace(/(?<!\*)\*(?!\s)(.+?)(?<!\s)\*(?!\*)/g, '<em>$1</em>');
		};
		const flush = function () {
			if (!buf.length) return;
			out.push('<p>' + inline(buf.join(' ')) + '</p>');
			buf = [];
		};
		lines.forEach(function (l) {
			const t = l.trim();
			if (!t) { flush(); return; }
			if (mdOn && /^(\*{3,}|-{3,}|_{3,})$/.test(t)) { flush(); out.push('<hr>'); return; }
			if (mdOn && /^>\s*(.+)$/.test(t)) { flush(); out.push('<blockquote><p>' + inline(t.replace(/^>\s*/, '')) + '</p></blockquote>'); return; }
			if (singleLine) { flush(); out.push('<p>' + inline(t) + '</p>'); }
			else { buf.push(t); }
		});
		flush();
		return out.join('');
	}

	const previewToggleBtn = document.getElementById('idn-qp-preview-toggle');
	if (previewToggleBtn) {
		previewToggleBtn.addEventListener('click', function () {
			const showing = chPreviewEl.style.display !== 'none';
			if (showing) {
				chPreviewEl.style.display = 'none';
				chContentEl.style.display = 'block';
				previewToggleBtn.textContent = '👁️ Pratinjau Baca';
			} else {
				const mdOn = document.getElementById('idn-qp-md-on').checked;
				const sLine = document.getElementById('idn-qp-single-line').checked;
				chPreviewEl.innerHTML = simpleMdPreview(chContentEl.value, mdOn, sLine) || '<p class="idn-qp-muted">Teks masih kosong.</p>';
				chContentEl.style.display = 'none';
				chPreviewEl.style.display = 'block';
				previewToggleBtn.textContent = '✏️ Kembali ke Editor';
			}
		});
	}

	// Submit Single Chapter
	const singleForm = document.getElementById('idn-qp-single-ch-form');
	const pubSingleBtn = document.getElementById('idn-qp-pub-single-btn');
	const singleResultEl = document.getElementById('idn-qp-single-result');

	if (singleForm) {
		singleForm.addEventListener('submit', function (e) {
			e.preventDefault();
			const pid = parseInt(novelSelectEl.value, 10);
			if (!pid) {
				alert('Pilih novel target terlebih dahulu di bagian atas.');
				novelSelectEl.focus();
				return;
			}

			// Pastikan jika user belum keluar dari kolom nama chapter, format gabungan tetap terpisah rapi
			runAutoSplitOnNameInput(false);

			const cName = chNameEl.value.trim();
			const cContent = chContentEl.value.trim();
			if (!cName || !cContent) {
				alert('Nama Chapter dan Isi Teks Chapter wajib diisi.');
				return;
			}

			pubSingleBtn.disabled = true;
			const origTxt = pubSingleBtn.textContent;
			pubSingleBtn.textContent = '⏳ Menerbitkan...';
			singleResultEl.style.display = 'none';

			postAjax('idn_qp_publish_chapter', {
				post_id: pid,
				volume_id: volSelectEl.value || 0,
				chapter_name: cName,
				chapter_name_extend: chExtEl.value.trim(),
				chapter_slug: chSlugEl.value.trim(),
				chapter_content: cContent,
				convert_markdown: document.getElementById('idn-qp-md-on').checked ? 1 : 0,
				single_line_para: document.getElementById('idn-qp-single-line').checked ? 1 : 0,
				dup_mode: document.getElementById('idn-qp-dup-mode').value,
				purge_cache: 1
			}).then(function (res) {
				if (!res || !res.success || !res.data) {
					singleResultEl.className = 'idn-qp-result-box is-error';
					singleResultEl.innerHTML = '<strong>Gagal:</strong> ' + escHtml((res && res.data && res.data.message) || 'Terjadi kesalahan.');
					singleResultEl.style.display = 'block';
					return;
				}

				const d = res.data;
				const novelTitle = novelSelectEl.options[novelSelectEl.selectedIndex].textContent.trim();

				singleResultEl.className = 'idn-qp-result-box';
				singleResultEl.innerHTML =
					'<strong>✅ ' + escHtml(d.chapter_name) + (d.chapter_ext ? ' — ' + escHtml(d.chapter_ext) : '') + ' (' + escHtml(d.message) + ')</strong> ' +
					'<a class="button button-small" style="margin-left:8px;" href="' + escHtml(d.url) + '" target="_blank" rel="noopener">📖 Baca Chapter</a>';
				singleResultEl.style.display = 'block';

				addHistory({
					badge: d.status === 'updated' ? '🔄 Update Ch' : (d.status === 'skipped' ? '⏭️ Skip Ch' : '⚡ Chapter Baru'),
					title: novelTitle + ' — ' + d.chapter_name,
					sub: d.chapter_ext || d.message,
					url: d.url,
					editUrl: IDN_QP.editBase + pid,
					time: new Date().toLocaleTimeString('id-ID')
				});

				if (document.getElementById('idn-qp-auto-next').checked && d.status !== 'skipped') {
					chNameEl.value = incrementChapterLabel(cName);
					chExtEl.value = '';
					chSlugEl.value = '';
					chContentEl.value = '';
					chPreviewEl.style.display = 'none';
					chContentEl.style.display = 'block';
					previewToggleBtn.textContent = '👁️ Pratinjau Baca';
					if (detectBarEl) detectBarEl.style.display = 'none';
					lastUndoSnapshot = null;
					updateWordStats();
					chContentEl.focus();
				}

				loadSelectedNovelInfo(pid, false);
			}).catch(function () {
				singleResultEl.className = 'idn-qp-result-box is-error';
				singleResultEl.innerHTML = '<strong>Gagal:</strong> Koneksi terputus.';
				singleResultEl.style.display = 'block';
			}).finally(function () {
				pubSingleBtn.disabled = false;
				pubSingleBtn.textContent = origTxt;
			});
		});
	}

	/* ======================================================================
	   MODE BORONGAN / BULK MULTI-CHAPTER (BATCH AJAX + SUB-JUDUL OTOMATIS)
	   ====================================================================== */
	const bulkRawEl = document.getElementById('idn-qp-bulk-raw');
	const bulkSplitModeEl = document.getElementById('idn-qp-bulk-split-mode');
	const bulkParseBtn = document.getElementById('idn-qp-bulk-parse-btn');
	const bulkSummaryEl = document.getElementById('idn-qp-bulk-summary');
	const bulkListWrap = document.getElementById('idn-qp-bulk-list-wrap');
	const bulkTbody = document.getElementById('idn-qp-bulk-tbody');
	const bulkCheckAll = document.getElementById('idn-qp-bulk-check-all');
	const bulkRunBtn = document.getElementById('idn-qp-bulk-run-btn');
	const bulkProgWrap = document.getElementById('idn-qp-bulk-progress');
	const bulkProgFill = document.getElementById('idn-qp-progress-fill');
	const bulkProgText = document.getElementById('idn-qp-progress-text');
	const insertSepBtn = document.getElementById('idn-qp-insert-sep');

	let parsedBulkChapters = [];

	if (insertSepBtn && bulkRawEl) {
		insertSepBtn.addEventListener('click', function () {
			const pos = bulkRawEl.selectionStart || bulkRawEl.value.length;
			const sep = '\n\n===CHAPTER===\n';
			bulkRawEl.value = bulkRawEl.value.slice(0, pos) + sep + bulkRawEl.value.slice(pos);
			bulkRawEl.focus();
		});
	}

	function parseBulkText() {
		const raw = bulkRawEl.value.replace(/\r\n/g, '\n').replace(/\r/g, '\n').trim();
		if (!raw) {
			alert('Tempel teks chapter terlebih dahulu.');
			return;
		}

		const mode = bulkSplitModeEl.value;
		const chunks = [];

		if (mode === 'marker' || raw.indexOf('===CHAPTER===') !== -1) {
			raw.split(/^\s*===CHAPTER===\s*$/m).forEach(function (part) {
				const p = part.trim();
				if (!p) return;
				const extracted = extractHeaderFromBody(p, currentNovelPrefix);
				if (extracted) {
					chunks.push({
						name: extracted.name,
						ext: extracted.ext,
						content: extracted.body.trim()
					});
				} else {
					const lines = p.split('\n');
					chunks.push({
						name: stripLineMarkdown(lines[0]).slice(0, 80) || 'Chapter',
						ext: '',
						content: lines.slice(1).join('\n').trim()
					});
				}
			});
		} else {
			// Deteksi otomatis baris header Chapter/Bab/Angka + dukungan format 2-baris
			const lines = raw.split('\n');
			let rawSegments = [];
			let curLines = [];

			lines.forEach(function (line, idx) {
				const prevIsBlankOrStart = (idx === 0) || (lines[idx - 1].trim() === '');
				const parsed = parseChapterHeaderLine(line, currentNovelPrefix);
				// Untuk pola angka polos (mis. "27. Judul"), pastikan didahului baris kosong/awal agar tidak salah potong daftar di tengah cerita
				const isPureNumericHeader = /^\s*(?:#{1,6}\s*)?(?:\*\*)?#?\d/.test(line);

				if (parsed.matched && (!isPureNumericHeader || prevIsBlankOrStart)) {
					if (curLines.length) {
						rawSegments.push(curLines.join('\n'));
					}
					curLines = [line];
				} else {
					curLines.push(line);
				}
			});
			if (curLines.length) {
				rawSegments.push(curLines.join('\n'));
			}

			rawSegments.forEach(function (seg) {
				const extracted = extractHeaderFromBody(seg, currentNovelPrefix);
				if (extracted && extracted.body.trim()) {
					chunks.push({
						name: extracted.name,
						ext: extracted.ext,
						content: extracted.body.trim()
					});
				} else if (seg.trim()) {
					chunks.push({
						name: (chNameEl && chNameEl.value.trim()) || (currentNovelPrefix + ' 1'),
						ext: '',
						content: seg.trim()
					});
				}
			});
		}

		parsedBulkChapters = chunks.filter(function (c) { return c.content.trim().length > 0; });

		if (!parsedBulkChapters.length) {
			bulkSummaryEl.style.color = '#dc2626';
			bulkSummaryEl.textContent = 'Tidak ada chapter valid yang terdeteksi.';
			bulkListWrap.style.display = 'none';
			return;
		}

		const withExtCount = parsedBulkChapters.filter(function (c) { return c.ext !== ''; }).length;
		bulkSummaryEl.style.color = '#059669';
		bulkSummaryEl.textContent = '✓ Terdeteksi ' + parsedBulkChapters.length + ' chapter (' + withExtCount + ' dengan sub-judul otomatis)!';

		bulkTbody.innerHTML = parsedBulkChapters.map(function (c, i) {
			const words = c.content.trim().split(/\s+/).length;
			const snippet = c.content.trim().replace(/\s+/g, ' ').slice(0, 95);
			return (
				'<tr data-bidx="' + i + '">' +
					'<td><input type="checkbox" class="idn-qp-bulk-cb" data-bidx="' + i + '" checked></td>' +
					'<td><input type="text" class="idn-qp-b-name" value="' + escHtml(c.name) + '"></td>' +
					'<td><input type="text" class="idn-qp-b-ext" value="' + escHtml(c.ext) + '" placeholder="Opsional"></td>' +
					'<td><small>' + words.toLocaleString('id-ID') + ' kata</small></td>' +
					'<td><small class="idn-qp-muted">' + escHtml(snippet) + '…</small></td>' +
					'<td><span class="idn-qp-st-badge" id="idn-qp-bst-' + i + '">Siap</span></td>' +
				'</tr>'
			);
		}).join('');

		bulkCheckAll.checked = true;
		bulkProgWrap.style.display = 'none';
		bulkListWrap.style.display = 'block';
	}

	if (bulkParseBtn) {
		bulkParseBtn.addEventListener('click', parseBulkText);
	}

	if (bulkCheckAll) {
		bulkCheckAll.addEventListener('change', function () {
			bulkTbody.querySelectorAll('.idn-qp-bulk-cb').forEach(function (cb) {
				cb.checked = bulkCheckAll.checked;
			});
		});
	}

	if (bulkRunBtn) {
		bulkRunBtn.addEventListener('click', async function () {
			const pid = parseInt(novelSelectEl.value, 10);
			if (!pid) {
				alert('Pilih novel target terlebih dahulu di bagian atas.');
				novelSelectEl.focus();
				return;
			}

			const rows = Array.from(bulkTbody.querySelectorAll('tr'));
			const queue = [];

			rows.forEach(function (tr) {
				const idx = parseInt(tr.dataset.bidx, 10);
				const cb = tr.querySelector('.idn-qp-bulk-cb');
				if (cb && cb.checked && parsedBulkChapters[idx]) {
					queue.push({
						idx: idx,
						name: tr.querySelector('.idn-qp-b-name').value.trim(),
						ext: tr.querySelector('.idn-qp-b-ext').value.trim(),
						content: parsedBulkChapters[idx].content
					});
				}
			});

			if (!queue.length) {
				alert('Centang minimal 1 chapter untuk diterbitkan.');
				return;
			}

			bulkRunBtn.disabled = true;
			bulkProgWrap.style.display = 'block';
			bulkProgFill.style.width = '0%';

			const mdOn = document.getElementById('idn-qp-bulk-md').checked ? 1 : 0;
			const sLine = document.getElementById('idn-qp-bulk-single-line').checked ? 1 : 0;
			const dupMode = document.getElementById('idn-qp-bulk-dup').value;
			const volId = volSelectEl.value || 0;
			const novelTitle = novelSelectEl.options[novelSelectEl.selectedIndex].textContent.trim();

			let okCount = 0;
			let skipCount = 0;
			let errCount = 0;

			for (let i = 0; i < queue.length; i++) {
				const item = queue[i];
				const stEl = document.getElementById('idn-qp-bst-' + item.idx);
				if (stEl) {
					stEl.className = 'idn-qp-st-badge';
					stEl.textContent = 'Proses...';
				}
				bulkProgText.textContent = 'Menerbitkan ' + (i + 1) + ' / ' + queue.length + ' (' + item.name + ')...';

				try {
					const res = await postAjax('idn_qp_publish_chapter', {
						post_id: pid,
						volume_id: volId,
						chapter_name: item.name,
						chapter_name_extend: item.ext,
						chapter_content: item.content,
						convert_markdown: mdOn,
						single_line_para: sLine,
						dup_mode: dupMode,
						purge_cache: 0
					});

					if (res && res.success && res.data) {
						const d = res.data;
						if (d.status === 'skipped') {
							skipCount++;
							if (stEl) {
								stEl.className = 'idn-qp-st-badge is-skip';
								stEl.textContent = 'Lewati';
							}
						} else {
							okCount++;
							if (stEl) {
								stEl.className = 'idn-qp-st-badge is-ok';
								stEl.innerHTML = '<a href="' + escHtml(d.url) + '" target="_blank" style="color:inherit;text-decoration:none;">✓ Terbit</a>';
							}
							addHistory({
								badge: d.status === 'updated' ? '🔄 Batch Update' : '📦 Batch Terbit',
								title: novelTitle + ' — ' + d.chapter_name,
								sub: d.chapter_ext || '',
								url: d.url,
								editUrl: IDN_QP.editBase + pid,
								time: new Date().toLocaleTimeString('id-ID')
							});
						}
					} else {
						errCount++;
						if (stEl) {
							stEl.className = 'idn-qp-st-badge is-err';
							stEl.textContent = 'Gagal';
						}
					}
				} catch (err) {
					errCount++;
					if (stEl) {
						stEl.className = 'idn-qp-st-badge is-err';
						stEl.textContent = 'Error';
					}
				}

				const pct = Math.round(((i + 1) / queue.length) * 100);
				bulkProgFill.style.width = pct + '%';
			}

			await postAjax('idn_qp_purge_cache', { post_id: pid }).catch(function () {});
			loadSelectedNovelInfo(pid, true);

			bulkProgText.textContent = 'Selesai! Terbit/Update: ' + okCount + ' • Dilewati: ' + skipCount + ' • Gagal: ' + errCount + ' (Cache dibersihkan)';
			bulkRunBtn.disabled = false;
		});
	}
})();