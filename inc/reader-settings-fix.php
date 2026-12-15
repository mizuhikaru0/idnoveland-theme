<?php
/**
 * Idnoveland: Mesin Pengaturan Baca (Aa Tampilan)
 * - Ukuran Teks, Jarak Baris, Gaya Huruf, Warna Kertas (5 Mode)
 * - Perataan Teks (Kiri / Justify) & Indentasi Awal Paragraf (Menjorok / Lurus)
 * - Sinkron otomatis lintas tab & Back/Forward Cache (bfcache) + pembersih spasi awal paragraf
 * File: madara-child/inc/reader-settings-fix.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_footer', 'idnoveland_reader_settings_engine_fix', 115 );
function idnoveland_reader_settings_engine_fix() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	?>
	<script id="idn-reader-settings-fix-js">
	(function () {
		'use strict';

		var STORAGE_KEY = 'idn_reader_prefs';
		var DEFAULTS = {
			fontSize: 18,
			lineHeight: 1.65,
			fontFamily: 'sans',
			paper: 'auto',
			textAlign: 'justify',
			textIndent: 'on'
		};

		var FONT_MAP = {
			sans: '"Google Sans Flex", "Google Sans", "Inter", -apple-system, BlinkMacSystemFont, sans-serif',
			inter: '"Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			serif: 'Georgia, "Cambria", "Times New Roman", serif'
		};

		function sanitizePrefs(raw) {
			var p = Object.assign({}, DEFAULTS);
			if (raw && typeof raw === 'object') {
				var fs = parseInt(raw.fontSize, 10);
				if (!isNaN(fs)) p.fontSize = Math.min(28, Math.max(13, fs));

				var lh = parseFloat(raw.lineHeight);
				if (!isNaN(lh) && lh >= 1.2 && lh <= 2.4) p.lineHeight = lh;

				if (raw.fontFamily && FONT_MAP[raw.fontFamily]) {
					p.fontFamily = raw.fontFamily;
				}

				if (['auto', 'white', 'sepia', 'amoled'].indexOf(raw.paper) !== -1) {
					p.paper = raw.paper;
				}

				if (raw.textAlign === 'left' || raw.textAlign === 'justify') {
					p.textAlign = raw.textAlign;
				}

				if (raw.textIndent === 'on' || raw.textIndent === 'off') {
					p.textIndent = raw.textIndent;
				}
			}
			return p;
		}

		function loadPrefs() {
			try {
				var saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
				return sanitizePrefs(saved);
			} catch (e) {
				return Object.assign({}, DEFAULTS);
			}
		}

		function savePrefs(prefs) {
			try {
				localStorage.setItem(STORAGE_KEY, JSON.stringify(prefs));
			} catch (e) {}
		}

		function closeEverySheet() {
			document.querySelectorAll('.idn-bottom-sheet.is-open').forEach(function (el) {
				el.classList.remove('is-open');
				el.setAttribute('aria-hidden', 'true');
			});
			document.querySelectorAll('.idn-bar-btn.is-active').forEach(function (btn) {
				btn.classList.remove('is-active');
			});
			var backdrop = document.getElementById('idn-sheet-backdrop');
			if (backdrop) backdrop.classList.remove('is-open');
			document.body.classList.remove('idn-toc-open');
		}

		// Bersihkan spasi/tab/NBSP manual di awal paragraf agar mode Lurus & Menjorok selalu presisi
		function normalizeLeadingIndentSpaces(container) {
			if (!container || container.dataset.idnSpacesCleaned === '1') return;
			container.dataset.idnSpacesCleaned = '1';

			var blocks = container.querySelectorAll('p, div:not([class*="idn-"])');
			blocks.forEach(function (el) {
				if (el.tagName === 'DIV' && el.querySelector('p, div, h1, h2, h3, h4, blockquote')) return;
				var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null, false);
				var firstText = null;
				while (walker.nextNode()) {
					var node = walker.currentNode;
					if (node.parentElement && node.parentElement.closest('.idn-scene-note-badge, .idn-scene-pin')) {
						continue;
					}
					if (node.nodeValue && node.nodeValue.length > 0) {
						firstText = node;
						break;
					}
				}
				if (firstText) {
					firstText.nodeValue = firstText.nodeValue.replace(/^[\t\u00A0\u2000-\u200B\u3000]+/, '');
					firstText.nodeValue = firstText.nodeValue.replace(/^ {2,}/, '');
				}
			});
		}

		function ensureTypographyRow() {
			var panel = document.getElementById('idn-reader-panel');
			if (!panel || document.getElementById('idn-row-paragraph-format')) return;

			var row = document.createElement('div');
			row.id = 'idn-row-paragraph-format';
			row.className = 'idn-panel-row idn-panel-row--split';
			row.innerHTML =
				'<div class="idn-panel-col">' +
					'<span class="idn-panel-label">Perataan Teks</span>' +
					'<div class="idn-panel-controls idn-panel-controls--two">' +
						'<button type="button" data-idn-align="left">Kiri</button>' +
						'<button type="button" data-idn-align="justify">Justify</button>' +
					'</div>' +
				'</div>' +
				'<div class="idn-panel-col">' +
					'<span class="idn-panel-label">Awal Paragraf</span>' +
					'<div class="idn-panel-controls idn-panel-controls--two">' +
						'<button type="button" data-idn-indent="on">Menjorok</button>' +
						'<button type="button" data-idn-indent="off">Lurus</button>' +
					'</div>' +
				'</div>';

			var paperBtn = panel.querySelector('button[data-idn-paper]');
			var paperRow = paperBtn ? paperBtn.closest('.idn-panel-row') : null;
			if (paperRow && paperRow.parentNode) {
				paperRow.parentNode.insertBefore(row, paperRow);
			} else {
				panel.appendChild(row);
			}
		}

		function initReaderSettingsFix() {
			var readingContainer = document.querySelector('.reading-content');
			if (!readingContainer) return;

			var textTarget = readingContainer.querySelector('.text-left') || readingContainer;
			var prefs = loadPrefs();

			document.body.classList.add('idn-reader-ready');
			normalizeLeadingIndentSpaces(textTarget);
			ensureTypographyRow();

			function applyAll(shouldSave) {
				ensureTypographyRow();

				var root = document.documentElement;
				var body = document.body;
				var fontStack = FONT_MAP[prefs.fontFamily] || FONT_MAP.sans;

				// 1. Terapkan variabel CSS global & inline langsung ke wadah teks bacaan
				root.style.setProperty('--idn-reader-fs', prefs.fontSize + 'px');
				root.style.setProperty('--idn-reader-lh', String(prefs.lineHeight));
				root.style.setProperty('--idn-reader-ff', fontStack);
				root.classList.add('idn-has-reader-prefs');

				[readingContainer, textTarget].forEach(function (el) {
					if (!el) return;
					el.style.setProperty('font-size', prefs.fontSize + 'px', 'important');
					el.style.setProperty('line-height', String(prefs.lineHeight), 'important');
					el.style.setProperty('font-family', fontStack, 'important');
				});

				// 2. Sinkronkan Warna Kertas pada <body> DAN <html>
				body.classList.remove('idn-paper-white', 'idn-paper-sepia', 'idn-paper-amoled');
				if (prefs.paper === 'auto') {
					root.removeAttribute('data-idn-paper');
				} else {
					root.setAttribute('data-idn-paper', prefs.paper);
					body.classList.add('idn-paper-' + prefs.paper);
				}

				// 3. Sinkronkan Perataan Teks & Indentasi Paragraf pada <body> DAN <html>
				body.classList.remove('idn-align-left', 'idn-align-justify');
				body.classList.add(prefs.textAlign === 'left' ? 'idn-align-left' : 'idn-align-justify');
				root.setAttribute('data-idn-align', prefs.textAlign);

				body.classList.remove('idn-indent-on', 'idn-indent-off');
				body.classList.add(prefs.textIndent === 'off' ? 'idn-indent-off' : 'idn-indent-on');
				root.setAttribute('data-idn-indent', prefs.textIndent);

				// 4. Perbarui label ukuran teks & status tombol aktif di #idn-reader-panel
				var sizeLabel = document.getElementById('idn-size-val');
				if (sizeLabel) sizeLabel.textContent = prefs.fontSize + 'px';

				var decBtn = document.getElementById('idn-font-dec');
				var incBtn = document.getElementById('idn-font-inc');
				if (decBtn) decBtn.disabled = prefs.fontSize <= 13;
				if (incBtn) incBtn.disabled = prefs.fontSize >= 28;

				document.querySelectorAll('#idn-reader-panel button[data-idn-font]').forEach(function (btn) {
					btn.classList.toggle('is-active', btn.getAttribute('data-idn-font') === prefs.fontFamily);
				});

				document.querySelectorAll('#idn-reader-panel button[data-idn-lh]').forEach(function (btn) {
					var val = parseFloat(btn.getAttribute('data-idn-lh'));
					btn.classList.toggle('is-active', !isNaN(val) && Math.abs(val - prefs.lineHeight) < 0.02);
				});

				document.querySelectorAll('#idn-reader-panel button[data-idn-paper]').forEach(function (btn) {
					btn.classList.toggle('is-active', btn.getAttribute('data-idn-paper') === prefs.paper);
				});

				document.querySelectorAll('#idn-reader-panel button[data-idn-align]').forEach(function (btn) {
					btn.classList.toggle('is-active', btn.getAttribute('data-idn-align') === prefs.textAlign);
				});

				document.querySelectorAll('#idn-reader-panel button[data-idn-indent]').forEach(function (btn) {
					btn.classList.toggle('is-active', btn.getAttribute('data-idn-indent') === prefs.textIndent);
				});

				if (shouldSave) {
					savePrefs(prefs);
				}
			}

			// Muat ulang preferensi terbaru dari localStorage tanpa menimpa data yang sudah tersimpan
			function syncFromStorage() {
				prefs = loadPrefs();
				applyAll(false);
			}

			// Sinkron otomatis saat tombol Back/Forward browser (bfcache), pindah tab, atau tab lain mengubah setelan
			window.addEventListener('pageshow', syncFromStorage);
			document.addEventListener('visibilitychange', function () {
				if (!document.hidden) syncFromStorage();
			});
			window.addEventListener('storage', function (e) {
				if (e.key === STORAGE_KEY) syncFromStorage();
			});

			// Tangkap klik pada seluruh kontrol Pengaturan Baca di fase capture
			document.addEventListener('click', function (e) {
				var target = e.target;
				if (!target || !target.closest) return;

				// Tombol buka/tutup "Aa Tampilan"
				var toggleBtn = target.closest('#idn-reader-toggle');
				if (toggleBtn) {
					var panel = document.getElementById('idn-reader-panel');
					var backdrop = document.getElementById('idn-sheet-backdrop');
					var bottomBar = document.getElementById('idn-bottom-bar');
					if (!panel) return;

					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();

					var wasOpen = panel.classList.contains('is-open');
					closeEverySheet();
					if (!wasOpen) {
						syncFromStorage();
						panel.classList.add('is-open');
						panel.setAttribute('aria-hidden', 'false');
						if (backdrop) backdrop.classList.add('is-open');
						toggleBtn.classList.add('is-active');
						if (bottomBar) bottomBar.classList.remove('is-hidden');
					}
					return;
				}

				// Tombol tutup (✕)
				var closeBtn = target.closest('#idn-reader-panel [data-close-sheet], #idn-chapter-popup [data-close-sheet]');
				if (closeBtn) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					closeEverySheet();
					return;
				}

				// Hanya proses klik di dalam #idn-reader-panel
				var inPanel = target.closest('#idn-reader-panel');
				if (!inPanel) return;

				var dec = target.closest('#idn-font-dec');
				if (dec) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					prefs = loadPrefs();
					if (prefs.fontSize > 13) {
						prefs.fontSize -= 1;
						applyAll(true);
					}
					return;
				}

				var inc = target.closest('#idn-font-inc');
				if (inc) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					prefs = loadPrefs();
					if (prefs.fontSize < 28) {
						prefs.fontSize += 1;
						applyAll(true);
					}
					return;
				}

				var resetBtn = target.closest('#idn-reset-prefs');
				if (resetBtn) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					prefs = Object.assign({}, DEFAULTS);
					applyAll(true);
					return;
				}

				var lhBtn = target.closest('button[data-idn-lh]');
				if (lhBtn) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					var nextLh = parseFloat(lhBtn.getAttribute('data-idn-lh'));
					if (!isNaN(nextLh)) {
						prefs = loadPrefs();
						prefs.lineHeight = nextLh;
						applyAll(true);
					}
					return;
				}

				var fontBtn = target.closest('button[data-idn-font]');
				if (fontBtn) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					var nextFont = fontBtn.getAttribute('data-idn-font');
					if (nextFont && FONT_MAP[nextFont]) {
						prefs = loadPrefs();
						prefs.fontFamily = nextFont;
						applyAll(true);
					}
					return;
				}

				var paperBtn = target.closest('button[data-idn-paper]');
				if (paperBtn) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					var nextPaper = paperBtn.getAttribute('data-idn-paper');
					if (['auto', 'white', 'sepia', 'amoled'].indexOf(nextPaper) !== -1) {
						prefs = loadPrefs();
						prefs.paper = nextPaper;
						applyAll(true);
					}
					return;
				}

				var alignBtn = target.closest('button[data-idn-align]');
				if (alignBtn) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					var nextAlign = alignBtn.getAttribute('data-idn-align');
					if (nextAlign === 'left' || nextAlign === 'justify') {
						prefs = loadPrefs();
						prefs.textAlign = nextAlign;
						applyAll(true);
					}
					return;
				}

				var indentBtn = target.closest('button[data-idn-indent]');
				if (indentBtn) {
					e.preventDefault();
					e.stopPropagation();
					e.stopImmediatePropagation();
					var nextIndent = indentBtn.getAttribute('data-idn-indent');
					if (nextIndent === 'on' || nextIndent === 'off') {
						prefs = loadPrefs();
						prefs.textIndent = nextIndent;
						applyAll(true);
					}
					return;
				}
			}, true);

			applyAll(false);
			requestAnimationFrame(function () { syncFromStorage(); });
			setTimeout(syncFromStorage, 150);
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', initReaderSettingsFix);
		} else {
			initReaderSettingsFix();
		}
	})();
	</script>
	<?php
}
