document.addEventListener('DOMContentLoaded', function () {
	if (typeof IDN_FI === 'undefined') return;

	const noticeEl = document.getElementById('idn-fi-notice');
	const parseBtn = document.getElementById('fi-parse-btn');
	const fileInput = document.getElementById('fi-file-input');
	const workspace = document.getElementById('fi-workspace');
	const tbody = document.getElementById('fi-tbody');
	const checkAll = document.getElementById('fi-check-all');
	const runBtn = document.getElementById('fi-run-btn');
	const stopBtn = document.getElementById('fi-stop-btn');
	const progWrap = document.getElementById('fi-progress-wrap');
	const progFill = document.getElementById('fi-progress-fill');
	const progText = document.getElementById('fi-progress-text');

	let currentJobId = '';
	let stopRequested = false;

	function showNotice(msg, type = 'info') {
		noticeEl.textContent = msg;
		noticeEl.className = 'idn-fi-notice is-' + type;
		noticeEl.style.display = 'block';
	}

	function escHtml(s) {
		return String(s || '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
	}

	async function postAjax(action, obj = {}) {
		const fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', IDN_FI.nonce);
		Object.keys(obj).forEach((k) => fd.append(k, obj[k]));
		const res = await fetch(IDN_FI.ajaxUrl, { method: 'POST', body: fd });
		return res.json();
	}

	// Pemotong kalimat pintar untuk mode Translate via Browser
	function smartSplit(text, maxChars = 1600) {
		const t = String(text || '').trim();
		if (t.length <= maxChars) return [t];
		const sentences = t.split(/(?<=[.!?。！？]["”’'」』)\]]?)\s+/u);
		const chunks = [];
		let buf = '';
		for (const s of sentences) {
			if (!s) continue;
			if ((buf + ' ' + s).trim().length > maxChars) {
				if (buf) chunks.push(buf.trim());
				if (s.length > maxChars) {
					let rem = s;
					while (rem.length > maxChars) {
						let cut = rem.lastIndexOf(' ', maxChars);
						if (cut < maxChars * 0.4) cut = maxChars;
						chunks.push(rem.slice(0, cut).trim());
						rem = rem.slice(cut).trim();
					}
					buf = rem;
				} else {
					buf = s;
				}
			} else {
				buf = buf ? buf + ' ' + s : s;
			}
		}
		if (buf.trim()) chunks.push(buf.trim());
		return chunks;
	}

	function parseGlossary(raw) {
		const pairs = [];
		String(raw || '').split(/\r?\n/).forEach((ln) => {
			const idx = ln.indexOf('=');
			if (idx === -1) return;
			const from = ln.slice(0, idx).trim();
			const to = ln.slice(idx + 1).trim();
			if (from && to) pairs.push({ from, to });
		});
		pairs.sort((a, b) => b.from.length - a.from.length);
		return pairs;
	}

	async function translateViaBrowser(paragraphs, subtitle, sl, glossaryRaw) {
		const pairs = parseGlossary(glossaryRaw);
		const hasSub = subtitle && subtitle.trim() !== '';
		const queue = hasSub ? [subtitle.trim(), ...paragraphs] : [...paragraphs];
		const tokenMap = {};

		// Kunci istilah glosarium
		if (pairs.length) {
			for (let i = 0; i < queue.length; i++) {
				let line = queue[i];
				pairs.forEach((p, pIdx) => {
					const token = 'ZXQ' + pIdx + 'XZ';
					const escaped = p.from.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
					const rx = /^[\x20-\x7E]+$/.test(p.from) ? new RegExp('\\b' + escaped + '\\b', 'g') : new RegExp(escaped, 'g');
					if (rx.test(line)) {
						line = line.replace(rx, token);
						tokenMap[pIdx] = p.to;
					}
				});
				queue[i] = line;
			}
		}

		// Pecah ke batch maks 1.600 karakter
		const units = [];
		queue.forEach((p, pIdx) => {
			smartSplit(p, 1600).forEach((part) => units.push({ pIdx, text: part }));
		});

		const batches = [];
		let cur = [];
		let curLen = 0;
		for (const u of units) {
			if (cur.length && curLen + u.text.length + 2 > 1600) {
				batches.push(cur);
				cur = [];
				curLen = 0;
			}
			cur.push(u);
			curLen += u.text.length + 2;
		}
		if (cur.length) batches.push(cur);

		const byP = {};
		for (let b = 0; b < batches.length; b++) {
			if (b > 0) await new Promise((r) => setTimeout(r, 450));
			const joined = batches[b].map((u) => u.text).join('\n');
			const url =
				'https://translate.googleapis.com/translate_a/single?client=gtx&sl=' +
				encodeURIComponent(sl) +
				'&tl=id&dt=t&q=' +
				encodeURIComponent(joined);

			const resp = await fetch(url);
			if (!resp.ok) throw new Error('Browser Translate HTTP ' + resp.status);
			const data = await resp.json();
			const outText = (data[0] || []).map((seg) => seg[0] || '').join('');
			const outLines = outText.split(/\r?\n/).map((s) => s.trim()).filter(Boolean);

			const lastU = batches[b][batches[b].length - 1];
			outLines.forEach((ol, oi) => {
				const targetIdx = batches[b][oi] ? batches[b][oi].pIdx : lastU.pIdx;
				if (!byP[targetIdx]) byP[targetIdx] = [];
				byP[targetIdx].push(ol);
			});
		}

		const keys = Object.keys(byP).map(Number).sort((a, b) => a - b);
		let translated = keys.map((k) => byP[k].join(' '));

		// Kembalikan token glosarium
		if (Object.keys(tokenMap).length) {
			translated = translated.map((line) =>
				line.replace(/ZXQ\s*(\d+)\s*XZ/gi, (m, id) => (tokenMap[Number(id)] !== undefined ? tokenMap[Number(id)] : m))
			);
		}

		let newSub = subtitle;
		if (hasSub && translated.length) {
			newSub = translated.shift();
		}

		const html = translated.map((p) => '<p>' + escHtml(p) + '</p>').join('\n\n');
		return { subtitle: newSub, html };
	}

	// 1. Upload & Parse File
	parseBtn.addEventListener('click', async () => {
		if (!fileInput.files || !fileInput.files[0]) {
			return showNotice('Pilih file .epub, .docx, .txt, .md, atau .html terlebih dahulu.', 'error');
		}
		parseBtn.disabled = true;
		parseBtn.textContent = '⏳ Mengunggah & Mengurai...';

		const fd = new FormData();
		fd.append('action', 'idn_fi_upload_parse');
		fd.append('nonce', IDN_FI.nonce);
		fd.append('novel_file', fileInput.files[0]);

		try {
			const res = await fetch(IDN_FI.ajaxUrl, { method: 'POST', body: fd });
			const json = await res.json();
			if (!json.success) {
				showNotice((json.data && json.data.message) || 'Gagal mengurai file.', 'error');
			} else {
				currentJobId = json.data.job_id;
				document.getElementById('fi-total-found').textContent = json.data.total;
				document.getElementById('fi-range-to').value = Math.min(20, json.data.total);

				tbody.innerHTML = json.data.chapters
					.map(
						(c, i) => `
					<tr data-idx="${c.idx}">
						<td><input type="checkbox" class="fi-cb" checked></td>
						<td>${i + 1}</td>
						<td><input type="text" class="fi-name" value="${escHtml(c.name)}"></td>
						<td><input type="text" class="fi-sub" value="${escHtml(c.subtitle)}"></td>
						<td>${c.words.toLocaleString('id-ID')}</td>
						<td><small>${escHtml(c.snippet)}…</small></td>
						<td><span class="idn-fi-badge" id="fi-st-${c.idx}">Siap</span></td>
					</tr>`
					)
					.join('');

				checkAll.checked = true;
				workspace.style.display = 'block';
				showNotice('Berhasil mengurai ' + json.data.total + ' chapter! Pilih chapter yang ingin diterbitkan.', 'success');
			}
		} catch (e) {
			showNotice('Gagal mengunggah file (koneksi terputus atau ukuran file melebihi batas server).', 'error');
		} finally {
			parseBtn.disabled = false;
			parseBtn.textContent = '🔍 Unggah & Urai Daftar Chapter';
		}
	});

	// Centang Semua & Pilih Rentang
	checkAll.addEventListener('change', () => {
		tbody.querySelectorAll('.fi-cb').forEach((cb) => (cb.checked = checkAll.checked));
	});

	document.getElementById('fi-apply-range').addEventListener('click', () => {
		const from = Math.max(1, parseInt(document.getElementById('fi-range-from').value, 10) || 1);
		const to = Math.max(from, parseInt(document.getElementById('fi-range-to').value, 10) || from);
		const rows = tbody.querySelectorAll('tr');
		rows.forEach((tr, i) => {
			const num = i + 1;
			tr.querySelector('.fi-cb').checked = num >= from && num <= to;
		});
	});

	stopBtn.addEventListener('click', () => {
		stopRequested = true;
		stopBtn.disabled = true;
	});

	// 2. Proses & Terbitkan Batch
	runBtn.addEventListener('click', async () => {
		const mangaId = document.getElementById('fi-manga-id').value;
		if (!mangaId) return showNotice('Pilih Target Novel di Idnoveland terlebih dahulu.', 'error');
		if (!currentJobId) return showNotice('Unggah dan urai file terlebih dahulu.', 'error');

		const queue = [];
		tbody.querySelectorAll('tr').forEach((tr) => {
			if (tr.querySelector('.fi-cb').checked) {
				queue.push({
					idx: Number(tr.dataset.idx),
					name: tr.querySelector('.fi-name').value.trim(),
					sub: tr.querySelector('.fi-sub').value.trim(),
				});
			}
		});

		if (!queue.length) return showNotice('Centang minimal 1 chapter untuk diproses.', 'error');

		const trMode = document.getElementById('fi-tr-mode').value;
		const sourceLang = document.getElementById('fi-source-lang').value;
		const dupMode = document.getElementById('fi-dup-mode').value;
		const glossary = document.getElementById('fi-glossary').value;

		stopRequested = false;
		runBtn.disabled = true;
		stopBtn.style.display = 'inline-block';
		stopBtn.disabled = false;
		progWrap.style.display = 'block';

		let ok = 0, skip = 0, err = 0;

		for (let i = 0; i < queue.length; i++) {
			if (stopRequested) break;

			const item = queue[i];
			const stEl = document.getElementById('fi-st-' + item.idx);
			if (stEl) {
				stEl.className = 'idn-fi-badge';
				stEl.textContent = trMode === 'none' ? 'Terbit...' : 'Translate...';
			}
			progText.textContent = `Memproses ${i + 1} / ${queue.length}: ${item.name}...`;

			try {
				let readyHtml = '';
				let finalSub = item.sub;

				if (trMode === 'browser') {
					const rawRes = await postAjax('idn_fi_get_chapter_raw', { job_id: currentJobId, idx: item.idx });
					if (!rawRes.success) throw new Error((rawRes.data && rawRes.data.message) || 'Gagal baca teks.');
					const trOut = await translateViaBrowser(rawRes.data.paragraphs, item.sub, sourceLang, glossary);
					readyHtml = trOut.html;
					finalSub = trOut.subtitle;
				}

				const pubRes = await postAjax('idn_fi_publish_one', {
					job_id: currentJobId,
					idx: item.idx,
					manga_id: mangaId,
					chapter_name: item.name,
					chapter_subtitle: finalSub,
					tr_mode: trMode,
					source_lang: sourceLang,
					glossary: glossary,
					dup_mode: dupMode,
					ready_html: readyHtml,
				});

				if (pubRes.success) {
					if (pubRes.data.status === 'skipped') {
						skip++;
						if (stEl) { stEl.className = 'idn-fi-badge is-skip'; stEl.textContent = 'Lewati'; }
					} else {
						ok++;
						if (stEl) { stEl.className = 'idn-fi-badge is-ok'; stEl.textContent = '✓ ' + pubRes.data.message; }
					}
				} else {
					err++;
					if (stEl) { stEl.className = 'idn-fi-badge is-err'; stEl.textContent = 'Gagal'; }
				}
			} catch (e) {
				err++;
				if (stEl) {
					stEl.className = 'idn-fi-badge is-err';
					stEl.textContent = 'Error';
					stEl.title = e.message || '';
				}
			}

			progFill.style.width = Math.round(((i + 1) / queue.length) * 100) + '%';
		}

		await postAjax('idn_fi_purge_cache', { manga_id: mangaId }).catch(() => {});
		progText.textContent = `Selesai! Terbit/Timpa: ${ok} • Dilewati: ${skip} • Gagal: ${err}`;
		showNotice(progText.textContent, err > 0 && ok === 0 ? 'error' : 'success');

		runBtn.disabled = false;
		stopBtn.style.display = 'none';
	});
});