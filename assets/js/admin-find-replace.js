(function () {
	'use strict';

	const cfg = window.IDN_FR_PRO || {};
	if (!cfg.ajaxUrl) return;

	let presetsMap = cfg.presets || {};
	let lastPreviewItems = [];

	function escHtml(s) {
		return String(s || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function apiPost(action, data) {
		const fd = new URLSearchParams();
		fd.append('action', action);
		fd.append('nonce', cfg.nonce);
		Object.keys(data || {}).forEach(function (k) {
			if (data[k] !== undefined && data[k] !== null) {
				fd.append(k, data[k]);
			}
		});
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: fd.toString()
		}).then(function (r) {
			return r.json();
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		const rulesList = document.getElementById('idn-fr-rules-list');
		const optWhole = document.getElementById('idn-opt-whole');
		const optCase = document.getElementById('idn-opt-case');
		const optSmart = document.getElementById('idn-opt-smart');
		const optSmartWrap = document.getElementById('idn-opt-smart-wrap');
		const optHtml = document.getElementById('idn-opt-html');
		const optRegex = document.getElementById('idn-opt-regex');

		const statusBox = document.getElementById('idn-fr-status-box');
		const progressWrap = document.getElementById('idn-fr-progress-wrap');
		const progressLabel = document.getElementById('idn-fr-progress-label');
		const progressPct = document.getElementById('idn-fr-progress-pct');
		const progressFill = document.getElementById('idn-fr-progress-fill');

		const resultsCard = document.getElementById('idn-fr-results-card');
		const resultsTitle = document.getElementById('idn-fr-results-title');
		const resultsSub = document.getElementById('idn-fr-results-sub');
		const resultsList = document.getElementById('idn-fr-results-list');
		const selectAllCb = document.getElementById('idn-fr-select-all');

		function showStatus(msg, type) {
			statusBox.hidden = false;
			statusBox.className = 'idn-fr-status-box is-' + (type || 'info');
			statusBox.innerHTML = msg;
		}

		function syncSmartCaseAvailability() {
			const disabled = optCase.checked || optRegex.checked;
			if (disabled) optSmart.checked = false;
			optSmart.disabled = disabled;
			optSmartWrap.classList.toggle('is-disabled', disabled);
		}

		optCase.addEventListener('change', syncSmartCaseAvailability);
		optRegex.addEventListener('change', syncSmartCaseAvailability);
		syncSmartCaseAvailability();

		/* ==================================================================
		   1. BARIS ATURAN CARI & GANTI + IMPOR MASSAL
		   ================================================================== */
		function addRuleRow(findVal, repVal) {
			const row = document.createElement('div');
			row.className = 'idn-fr-rule-row';
			row.innerHTML =
				'<input type="text" class="idn-fr-find" placeholder="Cari teks (contoh: saya / Hero)..." value="' + escHtml(findVal || '') + '">' +
				'<span class="idn-fr-rule-arrow">→</span>' +
				'<input type="text" class="idn-fr-replace" placeholder="Ganti menjadi (kosongkan untuk menghapus)..." value="' + escHtml(repVal || '') + '">' +
				'<button type="button" class="idn-fr-rule-del" title="Hapus baris">✕</button>';

			row.querySelector('.idn-fr-rule-del').addEventListener('click', function () {
				if (rulesList.querySelectorAll('.idn-fr-rule-row').length > 1) {
					row.remove();
				} else {
					row.querySelector('.idn-fr-find').value = '';
					row.querySelector('.idn-fr-replace').value = '';
				}
			});
			rulesList.appendChild(row);
		}

		function getRules() {
			const out = [];
			rulesList.querySelectorAll('.idn-fr-rule-row').forEach(function (row) {
				const f = row.querySelector('.idn-fr-find').value;
				const r = row.querySelector('.idn-fr-replace').value;
				if (f !== '') out.push({ find: f, replace: r });
			});
			return out;
		}

		function getOpts() {
			return {
				whole_word: optWhole.checked ? 1 : 0,
				case_sensitive: optCase.checked ? 1 : 0,
				smart_case: optSmart.checked ? 1 : 0,
				html_safe: optHtml.checked ? 1 : 0,
				use_regex: optRegex.checked ? 1 : 0
			};
		}

		function getScopes() {
			const arr = [];
			document.querySelectorAll('.idn-fr-scope:checked').forEach(function (cb) {
				arr.push(cb.value);
			});
			return arr;
		}

		addRuleRow('', '');
		document.getElementById('idn-fr-add-rule').addEventListener('click', function () {
			addRuleRow('', '');
		});

		const bulkDrawer = document.getElementById('idn-fr-bulk-drawer');
		const bulkText = document.getElementById('idn-fr-bulk-text');
		document.getElementById('idn-fr-toggle-bulk').addEventListener('click', function () {
			bulkDrawer.hidden = !bulkDrawer.hidden;
		});
		document.getElementById('idn-fr-cancel-bulk').addEventListener('click', function () {
			bulkDrawer.hidden = true;
		});
		document.getElementById('idn-fr-apply-bulk').addEventListener('click', function () {
			const lines = bulkText.value.split(/\r?\n/);
			let added = 0;
			lines.forEach(function (line) {
				let clean = line.trim();
				if (!clean) return;
				// Dukung format RULE: "Lama" => "Baru" atau Lama => Baru / Lama -> Baru / Lama = Baru
				clean = clean.replace(/^RULE\s*:\s*/i, '');
				const m = clean.match(/^(.+?)\s*(?:=>|->|=)\s*(.*)$/);
				if (m) {
					const left = m[1].trim().replace(/^["']|["']$/g, '');
					const right = m[2].trim().replace(/^["']|["']$/g, '');
					if (left !== '') {
						if (added === 0 && getRules().length === 0) {
							rulesList.innerHTML = '';
						}
						addRuleRow(left, right);
						added++;
					}
				}
			});
			if (added > 0) {
				bulkText.value = '';
				bulkDrawer.hidden = true;
				showStatus('Berhasil menambahkan <strong>' + added + '</strong> pasangan aturan ke daftar.', 'info');
			} else {
				alert('Tidak ada pasangan valid yang terbaca. Gunakan pemisah => atau -> atau = per baris.');
			}
		});

		/* ==================================================================
		   2. NAVIGASI TAB DASHBOARD
		   ================================================================== */
		document.querySelectorAll('.idn-fr-tab').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const target = btn.dataset.frTab;
				document.querySelectorAll('.idn-fr-tab').forEach(function (t) {
					t.classList.toggle('is-active', t === btn);
				});
				document.querySelectorAll('.idn-fr-panel').forEach(function (p) {
					p.classList.toggle('is-active', p.id === 'idn-fr-panel-' + target);
				});
				if (target === 'history') loadHistory();
				if (target === 'presets') renderPresets();
			});
		});

		/* ==================================================================
		   3. PRATINJAU HASIL (DRY RUN + DIFF VISUAL)
		   ================================================================== */
		const previewBtn = document.getElementById('idn-fr-btn-preview');
		previewBtn.addEventListener('click', function () {
			const rules = getRules();
			const scopes = getScopes();
			if (!rules.length) {
				showStatus('Isi minimal satu kolom <strong>Cari Teks</strong> terlebih dahulu.', 'error');
				return;
			}
			if (!scopes.length) {
				showStatus('Centang minimal satu <strong>Bagian Web</strong> yang ingin dipindai.', 'error');
				return;
			}

			previewBtn.disabled = true;
			previewBtn.textContent = 'Memindai database...';
			resultsCard.hidden = true;
			progressWrap.hidden = true;
			showStatus('Sedang memindai konten web sesuai filter yang dipilih...', 'info');

			const opts = getOpts();
			apiPost('idn_fr_pro_preview', Object.assign({
				rules: JSON.stringify(rules),
				scopes: JSON.stringify(scopes),
				novel_id: document.getElementById('idn-fr-novel').value,
				chapter_filter: document.getElementById('idn-fr-chap-filter').value.trim()
			}, opts))
				.then(function (res) {
					if (!res.success) {
						showStatus((res.data && res.data.message) || 'Gagal memindai.', 'error');
						return;
					}
					const d = res.data;
					lastPreviewItems = d.matchedItems || [];

					if (!lastPreviewItems.length) {
						showStatus('Selesai memindai <strong>' + d.scannedCount + '</strong> bagian konten — tidak ditemukan teks yang cocok dengan aturan & opsi Anda.', 'info');
						return;
					}

					showStatus(
						'Ditemukan <strong>' + d.totalMatches + '</strong> kecocokan di <strong>' + d.totalItems + '</strong> bagian konten (dari ' + d.scannedCount + ' dipindai). Belum ada data yang diubah sampai Anda klik <strong>Eksekusi Ganti Terpilih</strong>.',
						'info'
					);

					resultsTitle.textContent = 'Pratinjau Perubahan (' + d.totalItems + ' item • ' + d.totalMatches + ' kecocokan)';
					resultsSub.textContent = 'Hilangkan centang pada item tertentu jika tidak ingin ikut diubah.';
					selectAllCb.checked = true;

					resultsList.innerHTML = lastPreviewItems.map(function (it, idx) {
						const links = [];
						if (it.viewUrl) links.push('<a href="' + escHtml(it.viewUrl) + '" target="_blank" rel="noopener">Lihat</a>');
						if (it.editUrl) links.push('<a href="' + escHtml(it.editUrl) + '" target="_blank" rel="noopener">Edit</a>');

						const snips = (it.snippets || []).map(function (s) {
							return '<div class="idn-fr-snippet">' + s + '</div>';
						}).join('');

						return (
							'<div class="idn-fr-item">' +
								'<input type="checkbox" class="idn-fr-item-cb" data-idx="' + idx + '" checked>' +
								'<div class="idn-fr-item-body">' +
									'<div class="idn-fr-item-top">' +
										'<span class="idn-fr-scope-badge">' + escHtml(it.scopeLabel) + '</span>' +
										'<span class="idn-fr-item-title">' + escHtml(it.label) + '</span>' +
										'<span class="idn-fr-count-badge">' + it.count + 'x cocok</span>' +
										'<span class="idn-fr-item-links">' + links.join(' • ') + '</span>' +
									'</div>' +
									'<div class="idn-fr-snippets">' + snips + '</div>' +
								'</div>' +
							'</div>'
						);
					}).join('');

					resultsCard.hidden = false;
					resultsCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
				})
				.catch(function () {
					showStatus('Koneksi terputus saat memindai. Coba perkecil filter novel atau coba ulang.', 'error');
				})
				.finally(function () {
					previewBtn.disabled = false;
					previewBtn.textContent = '🔎 Pratinjau Hasil (Dry Run)';
				});
		});

		selectAllCb.addEventListener('change', function () {
			resultsList.querySelectorAll('.idn-fr-item-cb').forEach(function (cb) {
				cb.checked = selectAllCb.checked;
			});
		});

		/* ==================================================================
		   4. EKSEKUSI PENGGANTIAN BERTAHAP (BATCH AJAX + PROGRESS BAR)
		   ================================================================== */
		const execBtn = document.getElementById('idn-fr-btn-execute');
		execBtn.addEventListener('click', async function () {
			const selected = [];
			resultsList.querySelectorAll('.idn-fr-item-cb:checked').forEach(function (cb) {
				const idx = parseInt(cb.dataset.idx, 10);
				if (lastPreviewItems[idx]) {
					selected.push({
						table: lastPreviewItems[idx].table,
						id: lastPreviewItems[idx].id,
						field: lastPreviewItems[idx].field,
						label: lastPreviewItems[idx].label,
						htmlSafe: lastPreviewItems[idx].htmlSafe
					});
				}
			});

			if (!selected.length) {
				alert('Pilih minimal satu item yang ingin diubah.');
				return;
			}

			if (!confirm('Yakin ingin mengubah ' + selected.length + ' item terpilih? Salinan asli otomatis disimpan di tab "Riwayat & Undo" agar bisa dibatalkan kapan saja.')) {
				return;
			}

			const rules = getRules();
			const opts = getOpts();
			const chunkSize = 15;
			let historyId = 0;
			let doneItems = 0;
			let totalUpdated = 0;
			let totalMatches = 0;

			execBtn.disabled = true;
			previewBtn.disabled = true;
			progressWrap.hidden = false;

			try {
				for (let i = 0; i < selected.length; i += chunkSize) {
					const chunk = selected.slice(i, i + chunkSize);
					const res = await apiPost('idn_fr_pro_execute_batch', Object.assign({
						rules: JSON.stringify(rules),
						items: JSON.stringify(chunk),
						history_id: historyId
					}, opts));

					if (!res.success) {
						throw new Error((res.data && res.data.message) || 'Terjadi kesalahan saat eksekusi batch.');
					}

					historyId = res.data.historyId || historyId;
					totalUpdated += res.data.batchUpdated || 0;
					totalMatches += res.data.batchMatches || 0;
					doneItems += chunk.length;

					const pct = Math.min(100, Math.round((doneItems / selected.length) * 100));
					progressLabel.textContent = 'Memproses ' + doneItems + ' dari ' + selected.length + ' item...';
					progressPct.textContent = pct + '%';
					progressFill.style.width = pct + '%';
				}

				showStatus(
					'✅ <strong>Selesai!</strong> Sebanyak <strong>' + totalMatches + '</strong> kemunculan pada <strong>' + totalUpdated + '</strong> item telah berhasil diganti. Jika perlu membatalkan, buka tab <strong>↩️ Riwayat &amp; Undo</strong> (jangan lupa bersihkan cache LiteSpeed jika aktif).',
					'success'
				);
				resultsCard.hidden = true;
			} catch (err) {
				showStatus('❌ ' + err.message, 'error');
			} finally {
				execBtn.disabled = false;
				previewBtn.disabled = false;
			}
		});

		/* ==================================================================
		   5. PRESET ATURAN TERSIMPAN
		   ================================================================== */
		document.getElementById('idn-fr-btn-save-preset').addEventListener('click', function () {
			const rules = getRules();
			if (!rules.length) {
				alert('Isi minimal satu aturan Cari & Ganti sebelum menyimpan preset.');
				return;
			}
			const name = prompt('Beri nama preset ini (misal: "Koreksi Istilah Novel Akademi" atau "Baku EYD"):');
			if (!name || !name.trim()) return;

			apiPost('idn_fr_pro_save_preset', {
				name: name.trim(),
				rules: JSON.stringify(rules),
				opts: JSON.stringify(getOpts())
			}).then(function (res) {
				if (!res.success) {
					alert((res.data && res.data.message) || 'Gagal menyimpan preset.');
					return;
				}
				presetsMap = res.data.presets || {};
				showStatus('📌 Preset <strong>' + escHtml(name.trim()) + '</strong> berhasil disimpan.', 'success');
			});
		});

		function renderPresets() {
			const host = document.getElementById('idn-fr-presets-list');
			const list = Object.values(presetsMap || {});
			if (!list.length) {
				host.innerHTML = '<p class="description">Belum ada preset tersimpan. Susun aturan di tab Cari &amp; Ganti lalu tekan <strong>Simpan Preset</strong>.</p>';
				return;
			}

			host.innerHTML = list.map(function (p) {
				const preview = (p.rules || []).slice(0, 3).map(function (r) {
					return escHtml(r.find) + ' → ' + escHtml(r.replace);
				}).join(' • ');
				return (
					'<div class="idn-fr-row-card">' +
						'<div>' +
							'<strong>' + escHtml(p.name) + ' (' + (p.rules ? p.rules.length : 0) + ' aturan)</strong>' +
							'<small>' + preview + (p.rules && p.rules.length > 3 ? ' …' : '') + '</small>' +
						'</div>' +
						'<div class="idn-fr-row-actions">' +
							'<button type="button" class="button button-primary button-small" data-load-preset="' + escHtml(p.id) + '">Muat ke Editor</button>' +
							'<button type="button" class="button button-small" style="color:#b91c1c;" data-del-preset="' + escHtml(p.id) + '">Hapus</button>' +
						'</div>' +
					'</div>'
				);
			}).join('');

			host.querySelectorAll('[data-load-preset]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					const p = presetsMap[btn.dataset.loadPreset];
					if (!p) return;
					rulesList.innerHTML = '';
					(p.rules || []).forEach(function (r) { addRuleRow(r.find, r.replace); });
					if (p.opts) {
						optWhole.checked = Boolean(p.opts.whole_word);
						optCase.checked = Boolean(p.opts.case_sensitive);
						optSmart.checked = Boolean(p.opts.smart_case);
						optHtml.checked = Boolean(p.opts.html_safe);
						optRegex.checked = Boolean(p.opts.use_regex);
						syncSmartCaseAvailability();
					}
					document.querySelector('[data-fr-tab="editor"]').click();
					showStatus('Preset <strong>' + escHtml(p.name) + '</strong> dimuat ke editor.', 'info');
				});
			});

			host.querySelectorAll('[data-del-preset]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					if (!confirm('Hapus preset ini?')) return;
					apiPost('idn_fr_pro_delete_preset', { preset_id: btn.dataset.delPreset }).then(function (res) {
						if (res.success) {
							presetsMap = res.data.presets || {};
							renderPresets();
						}
					});
				});
			});
		}

		/* ==================================================================
		   6. RIWAYAT & UNDO 1-KLIK
		   ================================================================== */
		function loadHistory() {
			const host = document.getElementById('idn-fr-history-list');
			host.innerHTML = '<p class="description">Memuat riwayat...</p>';
			apiPost('idn_fr_pro_get_history', {}).then(function (res) {
				if (!res.success) return;
				const items = (res.data && res.data.items) || [];
				if (!items.length) {
					host.innerHTML = '<p class="description">Belum ada riwayat penggantian teks.</p>';
					return;
				}
				host.innerHTML = items.map(function (h) {
					const flags = [];
					if (h.opts && h.opts.whole_word) flags.push('Whole Word');
					if (h.opts && h.opts.case_sensitive) flags.push('Case Sensitive');
					if (h.opts && h.opts.smart_case) flags.push('Smart Case');
					if (h.opts && h.opts.use_regex) flags.push('Regex');

					return (
						'<div class="idn-fr-row-card">' +
							'<div>' +
								'<strong>' + escHtml(h.summary) + '</strong>' +
								'<small>' + escHtml(h.date) + ' • ' + h.totalItems + ' item • ' + h.totalMatches + ' kecocokan' + (flags.length ? ' • [' + flags.join(', ') + ']' : '') + '</small>' +
							'</div>' +
							'<div class="idn-fr-row-actions">' +
								(h.undone
									? '<span class="idn-fr-undone-tag">✓ Sudah Dibatalkan</span>'
									: '<button type="button" class="button button-secondary" data-undo-id="' + h.id + '">↩️ Batalkan (Undo)</button>') +
							'</div>' +
						'</div>'
					);
				}).join('');

				host.querySelectorAll('[data-undo-id]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						if (!confirm('Kembalikan seluruh teks dari sesi ini ke kondisi sebelum diganti?')) return;
						btn.disabled = true;
						btn.textContent = 'Mengembalikan...';
						apiPost('idn_fr_pro_undo', { history_id: btn.dataset.undoId }).then(function (r) {
							if (!r.success) {
								alert((r.data && r.data.message) || 'Gagal melakukan Undo.');
								btn.disabled = false;
								btn.textContent = '↩️ Batalkan (Undo)';
								return;
							}
							alert(r.data.message);
							loadHistory();
						});
					});
				});
			});
		}

		document.getElementById('idn-fr-refresh-history').addEventListener('click', loadHistory);
	});
})();