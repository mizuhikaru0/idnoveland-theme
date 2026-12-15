

<?php

require_once get_stylesheet_directory() . '/inc/comments-forum.php';
require_once get_stylesheet_directory() . '/inc/header-theme-fix.php';
require_once get_stylesheet_directory() . '/inc/bookshelf-account-pro.php';
require_once get_stylesheet_directory() . '/inc/auth-signup-fix.php';
require_once get_stylesheet_directory() . '/inc/novel-requests.php';
require_once get_stylesheet_directory() . '/inc/anti-fouc.php';
require_once get_stylesheet_directory() . '/inc/announcements.php';
require_once get_stylesheet_directory() . '/inc/admin-find-replace.php';
require_once get_stylesheet_directory() . '/inc/admin-quick-publish.php';
require_once get_stylesheet_directory() . '/inc/reader-settings-fix.php';
require_once get_stylesheet_directory() . '/inc/chapter-numeric-sort.php';
require_once get_stylesheet_directory() . '/inc/reader-chapter-drawer.php';
require_once get_stylesheet_directory() . '/inc/chapter-end-badge.php';
require_once get_stylesheet_directory() . '/inc/epub-downloader.php';
require_once get_stylesheet_directory() . '/inc/bookshelf-stat-tabs.php';
require_once get_stylesheet_directory() . '/inc/admin-auto-updater.php';
require_once get_stylesheet_directory() . '/inc/admin-file-importer.php';
require_once get_stylesheet_directory() . '/inc/smart-related.php';
require_once get_stylesheet_directory() . '/inc/latest-controls.php';
require_once get_stylesheet_directory() . '/inc/seo-ai-booster.php';
require_once get_stylesheet_directory() . '/inc/instant-bookmark-fix.php';

// 1. Muat CSS tema induk di urutan awal (prioritas 10) agar warna Theme Options tidak tertimpa
add_action( 'wp_enqueue_scripts', 'madara_scripts_styles_child_theme', 10 );
function madara_scripts_styles_child_theme() {
	wp_enqueue_style( 'madara-css-child', get_parent_theme_file_uri() . '/style.css', array(
		'fontawesome',
		'bootstrap',
		'slick',
		'slick-theme'
	) );
}

// 2. Muat Google Fonts, style.css & Modul CSS Selektif di urutan akhir (prioritas 99)
add_action( 'wp_enqueue_scripts', 'idnoveland_custom_child_assets', 11 );
function idnoveland_custom_child_assets() {
	$css_dir = get_stylesheet_directory() . '/assets/css/';
	$css_uri = get_stylesheet_directory_uri() . '/assets/css/';

	wp_enqueue_style(
		'idnoveland-google-fonts',
		'https://fonts.googleapis.com/css2?family=Google+Sans+Flex:opsz,wght@6..144,400..700&family=Inter:wght@400;500;600;700&display=swap',
		array(),
		null
	);

	// CSS Global (style.css)
	wp_enqueue_style(
		'idnoveland-child-style',
		get_stylesheet_uri(),
		array( 'madara-css-child' ),
		filemtime( get_stylesheet_directory() . '/style.css' )
	);

	// Modul A: Halaman Depan, Katalog, Genre & Tag
	if ( is_front_page() || is_post_type_archive( 'wp-manga' ) || is_tax() ) {
		if ( file_exists( $css_dir . 'home-archive.css' ) ) {
			wp_enqueue_style( 'idn-mod-home', $css_uri . 'home-archive.css', array( 'idnoveland-child-style' ), filemtime( $css_dir . 'home-archive.css' ) );
		}
	}

	// Modul B & C: Halaman Info Novel & Halaman Baca Chapter
	if ( is_singular( 'wp-manga' ) ) {
		if ( file_exists( $css_dir . 'novel-profile.css' ) ) {
			wp_enqueue_style( 'idn-mod-profile', $css_uri . 'novel-profile.css', array( 'idnoveland-child-style' ), filemtime( $css_dir . 'novel-profile.css' ) );
		}
		if ( file_exists( $css_dir . 'reader.css' ) ) {
			wp_enqueue_style( 'idn-mod-reader', $css_uri . 'reader.css', array( 'idnoveland-child-style' ), filemtime( $css_dir . 'reader.css' ) );
		}
	}
}

/* Disable VC auto-update */
add_action( 'admin_init', 'madara_vc_disable_update', 9 );
function madara_vc_disable_update() {
	if ( function_exists( 'vc_license' ) && function_exists( 'vc_updater' ) && ! vc_license()->isActivated() ) {
		remove_filter( 'upgrader_pre_download', array( vc_updater(), 'preUpgradeFilter' ), 10 );
		remove_filter( 'pre_set_site_transient_update_plugins', array(
			vc_updater()->updateManager(),
			'check_update'
		) );
	}
}

/**
 * does not support Widgets Block Editor yet
 **/
function madara_theme_support() {
	remove_theme_support( 'widgets-block-editor' );
}
add_action( 'after_setup_theme', 'madara_theme_support' );

add_filter( 'madara_single_manga_thumb_size', function() {
	return 'full';
} );
add_filter( 'madara_manga_archive_thumb_size', function() {
	return 'full';
} );

// Paksa gambar di dalam .summary_image menggunakan file original/full
add_filter( 'post_thumbnail_html', function( $html, $post_id, $post_thumbnail_id, $size, $attr ) {
	if ( is_singular( 'wp-manga' ) ) {
		$full_image_url = wp_get_attachment_image_url( $post_thumbnail_id, 'full' );
		if ( $full_image_url ) {
			$html = wp_get_attachment_image( $post_thumbnail_id, 'full', false, array(
				'class' => 'img-responsive',
				'alt'   => get_the_title( $post_id ),
			) );
		}
	}
	return $html;
}, 99, 5 );

/* ========================================================
   IDNOVELAND MODERN READER: BOTTOM BAR & BOTTOM SHEET APP UI
   ======================================================== */
add_action( 'wp_footer', 'idnoveland_modern_reader_script', 99 );
function idnoveland_modern_reader_script() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const readingContainer = document.querySelector('.reading-content');
		if (!readingContainer) return;

		const textTarget = readingContainer.querySelector('.text-left') || readingContainer;

		// 1. Hitung jumlah kata & estimasi waktu baca (220 kata/menit)
		const rawText = (textTarget.innerText || '').trim();
		const wordCount = rawText ? rawText.split(/\s+/).length : 0;
		const readMinutes = Math.max(1, Math.round(wordCount / 220));

		if (wordCount > 30) {
			const metaBar = document.createElement('div');
			metaBar.className = 'idn-reader-meta';
			metaBar.innerHTML = '<span>⏱ ± ' + readMinutes + ' menit baca</span><span class="idn-dot">•</span><span>' + wordCount.toLocaleString('id-ID') + ' kata</span>';
			textTarget.parentNode.insertBefore(metaBar, textTarget);
		}

		// 2. Bilah Progres Baca di bagian paling atas layar
		const progressWrap = document.createElement('div');
		progressWrap.className = 'idn-read-progress';
		progressWrap.innerHTML = '<div class="idn-read-progress__bar"></div>';
		document.body.appendChild(progressWrap);
		const progressBar = progressWrap.querySelector('.idn-read-progress__bar');

		// 3. Ambil link Prev/Next, daftar chapter & halaman utama novel
		const prevLink = document.querySelector('.nav-links .nav-previous a, .nav-links a.prev_page');
		const nextLink = document.querySelector('.nav-links .nav-next a, .nav-links a.next_page');
		const nativeSelect = document.querySelector('select.single-chapter-select, .wp-manga-nav select, .select-view select, .c-selectpicker select');
		const crumbLinks = document.querySelectorAll('.c-breadcrumb ol.breadcrumb li a');
		const novelHomeUrl = crumbLinks.length >= 2 ? crumbLinks[crumbLinks.length - 1].href : '';

		const defaultPrefs = {
			fontSize: 18,
			lineHeight: 1.65,
			fontFamily: 'sans',
			paper: 'auto'
		};

		let prefs = Object.assign({}, defaultPrefs);
		try {
			const saved = JSON.parse(localStorage.getItem('idn_reader_prefs'));
			if (saved) prefs = Object.assign(prefs, saved);
		} catch (e) {}

		const fontMap = {
			sans: '"Google Sans Flex", "Google Sans", "Inter", sans-serif',
			inter: '"Inter", -apple-system, BlinkMacSystemFont, sans-serif',
			serif: 'Georgia, "Times New Roman", serif'
		};

		function applyPrefs() {
			textTarget.style.setProperty('font-size', prefs.fontSize + 'px', 'important');
			textTarget.style.setProperty('line-height', prefs.lineHeight, 'important');
			textTarget.style.setProperty('font-family', fontMap[prefs.fontFamily] || fontMap.sans, 'important');

			document.body.classList.remove('idn-paper-white', 'idn-paper-sepia', 'idn-paper-amoled');
			if (prefs.paper === 'white') document.body.classList.add('idn-paper-white');
			if (prefs.paper === 'sepia') document.body.classList.add('idn-paper-sepia');
			if (prefs.paper === 'amoled') document.body.classList.add('idn-paper-amoled');

			const sizeLabel = document.getElementById('idn-size-val');
			if (sizeLabel) sizeLabel.textContent = prefs.fontSize + 'px';

			document.querySelectorAll('[data-idn-font]').forEach(btn => {
				btn.classList.toggle('is-active', btn.getAttribute('data-idn-font') === prefs.fontFamily);
			});
			document.querySelectorAll('[data-idn-lh]').forEach(btn => {
				btn.classList.toggle('is-active', parseFloat(btn.getAttribute('data-idn-lh')) === prefs.lineHeight);
			});
			document.querySelectorAll('[data-idn-paper]').forEach(btn => {
				btn.classList.toggle('is-active', btn.getAttribute('data-idn-paper') === prefs.paper);
			});

			try {
				localStorage.setItem('idn_reader_prefs', JSON.stringify(prefs));
			} catch (e) {}
		}

		// 4. Bangun Backdrop, Bottom Sheet (Pengaturan & Daftar Chapter), dan Bottom Navigation Bar
		const readerShell = document.createElement('div');
		readerShell.className = 'idn-app-reader-ui';
		readerShell.innerHTML = `
			<div class="idn-sheet-backdrop" id="idn-sheet-backdrop"></div>

			<div class="idn-bottom-sheet" id="idn-reader-panel" aria-hidden="true">
				<div class="idn-sheet-handle"></div>
				<div class="idn-sheet-head">
					<span class="idn-sheet-title">Pengaturan Baca</span>
					<div class="idn-sheet-head-actions">
						<button type="button" id="idn-reset-prefs" class="idn-sheet-reset">Reset</button>
						<button type="button" class="idn-sheet-close" data-close-sheet aria-label="Tutup">✕</button>
					</div>
				</div>
				<div class="idn-panel-row">
					<span class="idn-panel-label">Ukuran Teks</span>
					<div class="idn-panel-controls">
						<button type="button" id="idn-font-dec">A-</button>
						<span id="idn-size-val">18px</span>
						<button type="button" id="idn-font-inc">A+</button>
					</div>
				</div>
				<div class="idn-panel-row">
					<span class="idn-panel-label">Jarak Baris</span>
					<div class="idn-panel-controls">
						<button type="button" data-idn-lh="1.45">Rapat</button>
						<button type="button" data-idn-lh="1.65">Normal</button>
						<button type="button" data-idn-lh="1.9">Lega</button>
					</div>
				</div>
				<div class="idn-panel-row">
					<span class="idn-panel-label">Gaya Huruf</span>
					<div class="idn-panel-controls">
						<button type="button" data-idn-font="sans">Modern</button>
						<button type="button" data-idn-font="inter">Inter</button>
						<button type="button" data-idn-font="serif">Buku</button>
					</div>
				</div>
				<div class="idn-panel-row">
					<span class="idn-panel-label">Warna Kertas</span>
					<div class="idn-panel-papers">
						<button type="button" data-idn-paper="auto">Auto</button>
						<button type="button" data-idn-paper="white" class="swatch-white">Putih</button>
						<button type="button" data-idn-paper="sepia" class="swatch-sepia">Sepia</button>
						<button type="button" data-idn-paper="amoled" class="swatch-amoled">Gelap</button>
					</div>
				</div>
			</div>

			<div class="idn-bottom-sheet" id="idn-chapter-popup" aria-hidden="true">
				<div class="idn-sheet-handle"></div>
				<div class="idn-sheet-head">
					<span class="idn-sheet-title">Daftar Chapter <small id="idn-chap-count"></small></span>
					<button type="button" class="idn-sheet-close" data-close-sheet aria-label="Tutup">✕</button>
				</div>
				<input type="text" id="idn-quick-chap-search" class="idn-quick-search" placeholder="Cari nomor atau judul chapter..." autocomplete="off">
				<div class="idn-quick-chap-list" id="idn-quick-chap-list"></div>
			</div>

			<nav class="idn-bottom-bar" id="idn-bottom-bar" aria-label="Navigasi Baca">
				<button type="button" class="idn-bar-btn" id="idn-quick-prev" ${prevLink ? '' : 'disabled'}>
					<span class="idn-bar-icon">‹</span>
					<span class="idn-bar-label">Prev</span>
				</button>
				<button type="button" class="idn-bar-btn" id="idn-chap-toggle">
					<span class="idn-bar-icon">☰</span>
					<span class="idn-bar-label">Daftar</span>
				</button>
				<button type="button" class="idn-bar-btn" id="idn-reader-toggle">
					<span class="idn-bar-icon idn-bar-icon--aa">Aa</span>
					<span class="idn-bar-label">Tampilan</span>
				</button>
				<button type="button" class="idn-bar-btn" id="idn-scroll-top">
					<span class="idn-bar-icon">↑</span>
					<span class="idn-bar-label">Atas</span>
				</button>
				<button type="button" class="idn-bar-btn" id="idn-quick-next" ${nextLink ? '' : 'disabled'}>
					<span class="idn-bar-icon">›</span>
					<span class="idn-bar-label">Next</span>
				</button>
			</nav>
		`;
		document.body.appendChild(readerShell);

		const backdrop = document.getElementById('idn-sheet-backdrop');
		const bottomBar = document.getElementById('idn-bottom-bar');
		const panel = document.getElementById('idn-reader-panel');
		const chapPopup = document.getElementById('idn-chapter-popup');
		const toggleBtn = document.getElementById('idn-reader-toggle');
		const chapToggleBtn = document.getElementById('idn-chap-toggle');
		const chapListBox = document.getElementById('idn-quick-chap-list');
		const chapSearch = document.getElementById('idn-quick-chap-search');
		const chapCount = document.getElementById('idn-chap-count');

		function closeAllSheets() {
			panel.classList.remove('is-open');
			panel.setAttribute('aria-hidden', 'true');
			chapPopup.classList.remove('is-open');
			chapPopup.setAttribute('aria-hidden', 'true');
			backdrop.classList.remove('is-open');
			toggleBtn.classList.remove('is-active');
			chapToggleBtn.classList.remove('is-active');
		}

		function openSheet(targetSheet, triggerBtn) {
			const alreadyOpen = targetSheet.classList.contains('is-open');
			closeAllSheets();
			if (!alreadyOpen) {
				targetSheet.classList.add('is-open');
				targetSheet.setAttribute('aria-hidden', 'false');
				backdrop.classList.add('is-open');
				triggerBtn.classList.add('is-active');
				bottomBar.classList.remove('is-hidden');
			}
		}

		// Isi daftar chapter dari dropdown Madara
		const hasSelectOptions = nativeSelect && nativeSelect.options && nativeSelect.options.length > 0;
		if (hasSelectOptions) {
			const options = Array.from(nativeSelect.options);
			if (chapCount) chapCount.textContent = '(' + options.length + ')';

			options.forEach(opt => {
				const itemBtn = document.createElement('button');
				itemBtn.type = 'button';
				itemBtn.className = 'idn-quick-chap-item' + (opt.selected ? ' is-current' : '');
				itemBtn.textContent = opt.textContent.trim();
				itemBtn.addEventListener('click', function() {
					const redirectUrl = opt.getAttribute('data-redirect');
					if (redirectUrl && /^https?:\/\//i.test(redirectUrl)) {
						window.location.href = redirectUrl;
					} else {
						nativeSelect.value = opt.value;
						nativeSelect.dispatchEvent(new Event('change', { bubbles: true }));
						if (window.jQuery) window.jQuery(nativeSelect).trigger('change');
					}
				});
				chapListBox.appendChild(itemBtn);
			});

			chapSearch.addEventListener('input', function() {
				const kw = this.value.trim().toLowerCase();
				chapListBox.querySelectorAll('.idn-quick-chap-item').forEach(btn => {
					btn.style.display = btn.textContent.toLowerCase().includes(kw) ? '' : 'none';
				});
			});
		}

		// Aksi tombol Bottom Bar
		document.getElementById('idn-quick-prev').addEventListener('click', function() {
			if (prevLink && prevLink.href) window.location.href = prevLink.href;
		});
		document.getElementById('idn-quick-next').addEventListener('click', function() {
			if (nextLink && nextLink.href) window.location.href = nextLink.href;
		});
		document.getElementById('idn-scroll-top').addEventListener('click', function() {
			closeAllSheets();
			window.scrollTo({ top: 0, behavior: 'smooth' });
		});

		toggleBtn.addEventListener('click', function(e) {
			e.stopPropagation();
			openSheet(panel, toggleBtn);
		});

		chapToggleBtn.addEventListener('click', function(e) {
			e.stopPropagation();
			if (hasSelectOptions) {
				openSheet(chapPopup, chapToggleBtn);
				if (chapPopup.classList.contains('is-open')) {
					const currentItem = chapListBox.querySelector('.is-current');
					if (currentItem) currentItem.scrollIntoView({ block: 'center' });
				}
			} else if (novelHomeUrl) {
				window.location.href = novelHomeUrl;
			}
		});

		backdrop.addEventListener('click', closeAllSheets);
		document.querySelectorAll('[data-close-sheet]').forEach(btn => {
			btn.addEventListener('click', closeAllSheets);
		});

		// Kontrol Pengaturan Baca
		document.getElementById('idn-font-dec').addEventListener('click', function() {
			if (prefs.fontSize > 14) { prefs.fontSize -= 1; applyPrefs(); }
		});
		document.getElementById('idn-font-inc').addEventListener('click', function() {
			if (prefs.fontSize < 26) { prefs.fontSize += 1; applyPrefs(); }
		});
		document.getElementById('idn-reset-prefs').addEventListener('click', function() {
			prefs = Object.assign({}, defaultPrefs);
			applyPrefs();
		});
		document.querySelectorAll('[data-idn-font]').forEach(btn => {
			btn.addEventListener('click', function() {
				prefs.fontFamily = this.getAttribute('data-idn-font');
				applyPrefs();
			});
		});
		document.querySelectorAll('[data-idn-lh]').forEach(btn => {
			btn.addEventListener('click', function() {
				prefs.lineHeight = parseFloat(this.getAttribute('data-idn-lh'));
				applyPrefs();
			});
		});
		document.querySelectorAll('[data-idn-paper]').forEach(btn => {
			btn.addEventListener('click', function() {
				prefs.paper = this.getAttribute('data-idn-paper');
				applyPrefs();
			});
		});

		applyPrefs();

		// 5. Progres Baca + Auto-Hide Bottom Bar saat scroll turun
		let lastScrollY = window.scrollY;
		window.addEventListener('scroll', function() {
			const rect = readingContainer.getBoundingClientRect();
			const totalHeight = readingContainer.offsetHeight - window.innerHeight;
			if (totalHeight <= 0) {
				progressBar.style.width = '100%';
			} else {
				const scrolled = Math.min(Math.max(-rect.top, 0), totalHeight);
				progressBar.style.width = ((scrolled / totalHeight) * 100).toFixed(1) + '%';
			}

			const currentY = window.scrollY;
			const anySheetOpen = panel.classList.contains('is-open') || chapPopup.classList.contains('is-open');
			const nearBottom = (window.innerHeight + currentY) >= (document.documentElement.scrollHeight - 120);

			if (anySheetOpen || currentY < 80 || nearBottom) {
				bottomBar.classList.remove('is-hidden');
			} else if (currentY > lastScrollY + 12) {
				bottomBar.classList.add('is-hidden');
			} else if (currentY < lastScrollY - 12) {
				bottomBar.classList.remove('is-hidden');
			}
			lastScrollY = currentY;
		}, { passive: true });

		// Ketuk teks bacaan untuk memunculkan/menyembunyikan bilah bawah
		readingContainer.addEventListener('click', function(e) {
			if (e.target.closest('a, button, input, select')) return;
			if (panel.classList.contains('is-open') || chapPopup.classList.contains('is-open')) return;
			bottomBar.classList.toggle('is-hidden');
		});

		// 6. Pintasan Keyboard PC (Panah Kiri/Kanan & Esc)
		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape') {
				closeAllSheets();
				return;
			}
			const tag = (e.target.tagName || '').toLowerCase();
			if (tag === 'input' || tag === 'textarea' || tag === 'select' || e.target.isContentEditable) return;

			if (e.key === 'ArrowLeft' && prevLink && prevLink.href) {
				window.location.href = prevLink.href;
			} else if (e.key === 'ArrowRight' && nextLink && nextLink.href) {
				window.location.href = nextLink.href;
			}
		});
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND CHAPTER LIST TOOLS: CARI, URUTKAN, RIWAYAT & PAGINATION
   ======================================================== */
add_action( 'wp_footer', 'idnoveland_chapter_list_enhancer', 100 );
function idnoveland_chapter_list_enhancer() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		// 1. Simpan riwayat jika sedang membuka halaman baca chapter
		if (document.querySelector('.reading-content')) {
			try {
				const readHistory = JSON.parse(localStorage.getItem('idn_read_chapters') || '[]');
				const currentPath = window.location.pathname.replace(/\/+$/, '');
				if (currentPath && !readHistory.includes(currentPath)) {
					readHistory.push(currentPath);
					if (readHistory.length > 500) readHistory.shift();
					localStorage.setItem('idn_read_chapters', JSON.stringify(readHistory));
				}
			} catch (e) {}
			return;
		}

		// 2. Fungsi pasang toolbar cari, urutkan & pagination Prev / Angka / Next
		function initChapterTools() {
			const chapterWrap = document.querySelector('.listing-chapters_wrap');
			if (!chapterWrap) return false;

			const chapterList = chapterWrap.querySelector('ul.main.version-chap, ul.version-chap');
			if (!chapterList) return false;

			if (chapterWrap.dataset.idnPaginated === '1') return true;
			chapterWrap.dataset.idnPaginated = '1';

			let readHistory = [];
			try {
				readHistory = JSON.parse(localStorage.getItem('idn_read_chapters') || '[]');
			} catch (e) {}

			let allItems = Array.from(chapterList.querySelectorAll(':scope > li.wp-manga-chapter'));
			const totalCount = allItems.length;
			const perPage = 10; // Jumlah chapter per halaman
			let currentPage = 1;
			let filteredItems = allItems.slice();

			// Bersihkan teks "ago" & tandai chapter yang sudah dibaca
			allItems.forEach(item => {
				const link = item.querySelector('a');
				if (link) {
					const linkPath = new URL(link.href, window.location.origin).pathname.replace(/\/+$/, '');
					if (readHistory.includes(linkPath)) {
						item.classList.add('is-read');
						if (!link.querySelector('.idn-read-tag')) {
							const tag = document.createElement('span');
							tag.className = 'idn-read-tag';
							tag.textContent = 'Dibaca';
							link.appendChild(tag);
						}
					}
				}

				const dateEl = item.querySelector('.chapter-release-date i, .chapter-release-date');
				if (dateEl && dateEl.textContent.includes('ago')) {
					dateEl.textContent = dateEl.textContent.replace(/\bago\b/gi, 'lalu');
				}
			});

			// Pasang toolbar pencarian & balik urutan
			const toolbar = document.createElement('div');
			toolbar.className = 'idn-chapter-toolbar';
			toolbar.innerHTML = `
				<div class="idn-chapter-search">
					<span class="idn-search-icon">🔍</span>
					<input type="text" id="idn-chapter-filter" placeholder="Cari dari ${totalCount} chapter..." autocomplete="off">
				</div>
				<button type="button" id="idn-chapter-sort" class="idn-sort-btn" title="Balik urutan chapter">
					<span>Terbaru ↕ Awal</span>
				</button>
			`;
			chapterWrap.insertBefore(toolbar, chapterWrap.firstChild);

			// Wadah pesan kosong jika hasil pencarian tidak ditemukan
			const emptyMsg = document.createElement('div');
			emptyMsg.className = 'idn-chap-empty';
			emptyMsg.textContent = 'Chapter tidak ditemukan.';
			emptyMsg.style.display = 'none';
			chapterList.parentNode.insertBefore(emptyMsg, chapterList.nextSibling);

			// Wadah pagination (Prev, Angka, Next)
			const paginationBox = document.createElement('nav');
			paginationBox.className = 'idn-chap-pagination';
			paginationBox.setAttribute('aria-label', 'Navigasi Halaman Chapter');
			emptyMsg.parentNode.insertBefore(paginationBox, emptyMsg.nextSibling);

			function getPageNumbers(current, total) {
				if (total <= 5) {
					return Array.from({ length: total }, (_, i) => i + 1);
				}
				const pages = [1];
				if (current > 3) pages.push('...');
				const start = Math.max(2, current - 1);
				const end = Math.min(total - 1, current + 1);
				for (let i = start; i <= end; i++) pages.push(i);
				if (current < total - 2) pages.push('...');
				pages.push(total);
				return pages;
			}

			function renderPage(shouldScroll) {
				const totalPages = Math.max(1, Math.ceil(filteredItems.length / perPage));
				if (currentPage > totalPages) currentPage = totalPages;
				if (currentPage < 1) currentPage = 1;

				const startIdx = (currentPage - 1) * perPage;
				const endIdx = startIdx + perPage;

				// Sembunyikan semua dulu, lalu tampilkan yang masuk halaman aktif
				allItems.forEach(item => {
					item.classList.add('idn-chap-hidden');
				});

				if (filteredItems.length === 0) {
					emptyMsg.style.display = 'block';
					paginationBox.innerHTML = '';
					return;
				}

				emptyMsg.style.display = 'none';
				filteredItems.slice(startIdx, endIdx).forEach(item => {
					item.classList.remove('idn-chap-hidden');
				});

				// Bangun tombol Prev, Angka, Next
				paginationBox.innerHTML = '';
				if (totalPages <= 1) return;

				const prevBtn = document.createElement('button');
				prevBtn.type = 'button';
				prevBtn.className = 'idn-pg-btn idn-pg-nav';
				prevBtn.textContent = '‹ Prev';
				prevBtn.disabled = currentPage === 1;
				prevBtn.addEventListener('click', function() {
					if (currentPage > 1) {
						currentPage--;
						renderPage(true);
					}
				});
				paginationBox.appendChild(prevBtn);

				getPageNumbers(currentPage, totalPages).forEach(p => {
					if (p === '...') {
						const dots = document.createElement('span');
						dots.className = 'idn-pg-dots';
						dots.textContent = '…';
						paginationBox.appendChild(dots);
					} else {
						const numBtn = document.createElement('button');
						numBtn.type = 'button';
						numBtn.className = 'idn-pg-btn' + (p === currentPage ? ' is-active' : '');
						numBtn.textContent = p;
						numBtn.addEventListener('click', function() {
							if (p !== currentPage) {
								currentPage = p;
								renderPage(true);
							}
						});
						paginationBox.appendChild(numBtn);
					}
				});

				const nextBtn = document.createElement('button');
				nextBtn.type = 'button';
				nextBtn.className = 'idn-pg-btn idn-pg-nav';
				nextBtn.textContent = 'Next ›';
				nextBtn.disabled = currentPage === totalPages;
				nextBtn.addEventListener('click', function() {
					if (currentPage < totalPages) {
						currentPage++;
						renderPage(true);
					}
				});
				paginationBox.appendChild(nextBtn);

				if (shouldScroll) {
					const topPos = chapterWrap.getBoundingClientRect().top + window.pageYOffset - 80;
					window.scrollTo({ top: Math.max(0, topPos), behavior: 'smooth' });
				}
			}

			// Pencarian chapter instan
			const filterInput = document.getElementById('idn-chapter-filter');
			filterInput.addEventListener('input', function() {
				const keyword = this.value.trim().toLowerCase();
				filteredItems = allItems.filter(item => (item.textContent || '').toLowerCase().includes(keyword));
				currentPage = 1;
				renderPage(false);
			});

			// Balik urutan chapter
			const sortBtn = document.getElementById('idn-chapter-sort');
			sortBtn.addEventListener('click', function() {
				allItems.reverse();
				allItems.forEach(item => chapterList.appendChild(item));
				const keyword = filterInput.value.trim().toLowerCase();
				filteredItems = allItems.filter(item => (item.textContent || '').toLowerCase().includes(keyword));
				currentPage = 1;
				this.classList.toggle('is-reversed');
				renderPage(false);
			});

			renderPage(false);
			return true;
		}

		if (!initChapterTools()) {
			const observer = new MutationObserver(function() {
				if (initChapterTools()) {
					observer.disconnect();
				}
			});
			observer.observe(document.body, { childList: true, subtree: true });
		}
	});
	</script>
	<?php
}

/* ========================================================
   ARAHKAN KATALOG, GENRE, TAG & TAHUN RILIS KE TEMPLATE APP BARU
   ======================================================== */
add_filter( 'template_include', 'idnoveland_override_manga_archive_template', 999 );
function idnoveland_override_manga_archive_template( $template ) {
	if (
		is_post_type_archive( 'wp-manga' ) ||
		is_tax( array( 'wp-manga-genre', 'wp-manga-tag', 'wp-manga-release' ) ) ||
		( is_search() && get_query_var( 'post_type' ) === 'wp-manga' )
	) {
		$custom_archive = get_stylesheet_directory() . '/archive-wp-manga.php';
		if ( file_exists( $custom_archive ) ) {
			return $custom_archive;
		}
	}
	return $template;
}

/* ========================================================
   IDNOVELAND MODERN NOVEL PROFILE V2: FULL APP REDESIGN
   ======================================================== */
add_action( 'wp_footer', 'idnoveland_modern_profile_script', 101 );
function idnoveland_modern_profile_script() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		// Hanya aktif di halaman info novel (bukan halaman baca chapter)
		if (document.querySelector('.reading-content')) return;

		const profileWrap = document.querySelector('.profile-manga');
		const tabSummary = document.querySelector('.profile-manga .tab-summary');
		const summaryCard = document.querySelector('.profile-manga .summary_content');
		if (!profileWrap || !tabSummary || !summaryCard) return;

		document.body.classList.add('idn-novel-info-page');

		// 1. Pasang latar belakang blur dari sampul novel
		const coverWrap = tabSummary.querySelector('.summary_image');
		const coverImg = coverWrap ? coverWrap.querySelector('img') : null;
		if (coverImg && coverImg.src && !profileWrap.querySelector('.idn-profile-backdrop')) {
			const backdrop = document.createElement('div');
			backdrop.className = 'idn-profile-backdrop';
			backdrop.style.backgroundImage = 'url("' + coverImg.src + '")';
			profileWrap.insertBefore(backdrop, profileWrap.firstChild);
		}

		// 2. Gabungkan item .post-status (Release, Status) ke dalam .post-content
		const postContent = summaryCard.querySelector('.post-content');
		const postStatus = summaryCard.querySelector('.post-status');
		if (postContent && postStatus) {
			postStatus.querySelectorAll(':scope > .post-content_item').forEach(item => {
				postContent.appendChild(item);
			});
		}

		// 3. Ambil data ringkas untuk Hero Meta Chips (Status, Rating, Author, Release)
		const getMetaText = (keyword) => {
			if (!postContent) return '';
			const items = postContent.querySelectorAll('.post-content_item');
			for (const item of items) {
				const h = (item.querySelector('.summary-heading')?.textContent || '').trim().toLowerCase();
				if (h.includes(keyword)) {
					return (item.querySelector('.summary-content')?.textContent || '').replace(/\s+/g, ' ').trim();
				}
			}
			return '';
		};

		const statusVal = getMetaText('status');
		const authorVal = getMetaText('author');
		const releaseVal = getMetaText('release');
		const typeVal = getMetaText('type');
		const scoreEl = summaryCard.querySelector('.post-rating .score, .post-total-rating .score');
		const scoreVal = scoreEl ? scoreEl.textContent.trim() : '';

		// 4. Susun ulang Hero atas: Sampul (kiri) + Judul & Info Inti (kanan) + Aksi Cepat
		const postTitle = profileWrap.querySelector('.post-title');
		const initLinks = summaryCard.querySelector('#init-links');
		const mangaAction = summaryCard.querySelector('.manga-action');

		if (!tabSummary.querySelector('.idn-hero-layout')) {
			const heroLayout = document.createElement('div');
			heroLayout.className = 'idn-hero-layout';

			const heroTop = document.createElement('div');
			heroTop.className = 'idn-hero-top';

			const heroInfo = document.createElement('div');
			heroInfo.className = 'idn-hero-info';

			if (coverWrap) heroTop.appendChild(coverWrap);
			if (postTitle) heroInfo.appendChild(postTitle);

			// Chips info ringkas di bawah judul
			const chipsWrap = document.createElement('div');
			chipsWrap.className = 'idn-hero-chips';
			if (statusVal) {
				chipsWrap.innerHTML += '<span class="idn-chip idn-chip--status">' + statusVal + '</span>';
			}
			if (typeVal) {
				chipsWrap.innerHTML += '<span class="idn-chip">' + typeVal + '</span>';
			}
			if (scoreVal) {
				chipsWrap.innerHTML += '<span class="idn-chip idn-chip--star">★ ' + scoreVal + '</span>';
			}
			if (releaseVal) {
				chipsWrap.innerHTML += '<span class="idn-chip">' + releaseVal + '</span>';
			}
			if (chipsWrap.children.length) heroInfo.appendChild(chipsWrap);

			if (authorVal) {
				const authorLine = document.createElement('div');
				authorLine.className = 'idn-hero-author';
				authorLine.innerHTML = '<span>Oleh</span> <strong>' + authorVal + '</strong>';
				heroInfo.appendChild(authorLine);
			}

			heroTop.appendChild(heroInfo);
			heroLayout.appendChild(heroTop);

			// Tombol Aksi Cepat (Continue reading / Read First-Last + Bookmark & Komentar)
			if (initLinks || mangaAction) {
				const actionBox = document.createElement('div');
				actionBox.className = 'idn-hero-actions';
				if (initLinks) actionBox.appendChild(initLinks);
				if (mangaAction) actionBox.appendChild(mangaAction);
				heroLayout.appendChild(actionBox);
			}

			tabSummary.insertBefore(heroLayout, tabSummary.firstChild);
		}

		// 5. Pindahkan kartu Detail & Rating ke bawah Sinopsis (SUMMARY) agar Sinopsis tampil lebih dulu
		const mainContent = document.querySelector('.c-page__content');
		const descSummary = mainContent ? mainContent.querySelector('.description-summary') : null;
		const summaryWrapOld = tabSummary.querySelector('.summary_content_wrap');

		if (mainContent && descSummary && !document.querySelector('.idn-detail-section')) {
			const detailSection = document.createElement('section');
			detailSection.className = 'idn-detail-section';
			detailSection.innerHTML = '<div class="c-blog__heading style-2"><h2 class="h4">DETAIL NOVEL</h2></div>';
			detailSection.appendChild(summaryCard);

			descSummary.insertAdjacentElement('afterend', detailSection);
			if (summaryWrapOld) summaryWrapOld.style.display = 'none';
		}

		// 6. Gabungkan skor rata-rata ke bar Rating & susun ulang metadata agar simetris
		if (postContent) {
			const ratingBox = summaryCard.querySelector('.post-rating');
			const avgEl = summaryCard.querySelector('#averagerate');
			const countEl = summaryCard.querySelector('#countrate');

			if (ratingBox && avgEl && !ratingBox.querySelector('.idn-rating-summary')) {
				const avgNum = parseFloat(avgEl.textContent.trim()) || 0;
				const countNum = countEl ? countEl.textContent.trim() : '0';
				const summaryBadge = document.createElement('div');
				summaryBadge.className = 'idn-rating-summary';
				summaryBadge.innerHTML =
					'<span class="idn-rating-score">★ ' + avgNum.toFixed(1) + '<small>/5</small></span>' +
					'<span class="idn-rating-count">' + countNum + ' ulasan</span>';
				ratingBox.insertBefore(summaryBadge, ratingBox.firstChild);
			}

			let itemAlt = null, itemGenre = null, itemTag = null;
			const shortItems = {};

			postContent.querySelectorAll(':scope > .post-content_item').forEach(item => {
				const h = (item.querySelector('.summary-heading')?.textContent || '').trim().toLowerCase();
				const contentEl = item.querySelector('.summary-content');

				if (h.includes('rating')) {
					item.style.display = 'none';
				} else if (h.includes('alternative')) {
					item.classList.add('idn-meta-full');
					itemAlt = item;
				} else if (item.querySelector('.genres-content')) {
					item.classList.add('idn-meta-full');
					itemGenre = item;
				} else if (item.querySelector('.tags-content')) {
					item.classList.add('idn-meta-full');
					itemTag = item;
				} else if (h.includes('author')) {
					shortItems.author = item;
				} else if (h.includes('artist')) {
					shortItems.artist = item;
				} else if (h.includes('type')) {
					shortItems.type = item;
				} else if (h.includes('release')) {
					shortItems.release = item;
				} else if (h.includes('status')) {
					if (contentEl) {
						const stText = contentEl.textContent.trim();
						const isOngoing = stText.toLowerCase().includes('ongoing');
						contentEl.innerHTML = '<span class="idn-status-pill ' + (isOngoing ? 'is-ongoing' : 'is-completed') + '">' + stText + '</span>';
					}
					shortItems.status = item;
				} else if (h.includes('rank')) {
					if (contentEl) {
						const rawRank = contentEl.textContent.trim();
						const match = rawRank.match(/^(\d+(?:st|nd|rd|th)),\s*it has\s*([\d.,]+)\s*monthly views/i);
						if (match) {
							contentEl.textContent = '#' + match[1] + ' (' + match[2] + ' views/bln)';
						}
					}
					shortItems.rank = item;
				}
			});

			const orderedList = [
				itemAlt,
				shortItems.author,
				shortItems.artist,
				shortItems.type,
				shortItems.release,
				shortItems.status,
				shortItems.rank,
				itemGenre,
				itemTag
			];
			orderedList.forEach(el => {
				if (el) postContent.appendChild(el);
			});
		}

		// 7. Lipat Tag otomatis jika lebih dari 8
		const tagsWrap = summaryCard.querySelector('.tags-content');
		if (tagsWrap && !tagsWrap.querySelector('.idn-tag-toggle')) {
			const tagLinks = Array.from(tagsWrap.querySelectorAll('a'));
			const maxVisible = 8;
			if (tagLinks.length > maxVisible) {
				const hiddenTags = tagLinks.slice(maxVisible);
				hiddenTags.forEach(tag => tag.classList.add('idn-tag-hidden'));

				const moreBtn = document.createElement('button');
				moreBtn.type = 'button';
				moreBtn.className = 'idn-tag-toggle';
				moreBtn.textContent = '+' + hiddenTags.length + ' lainnya';
				moreBtn.addEventListener('click', function() {
					const isExpanded = tagsWrap.classList.toggle('is-expanded');
					hiddenTags.forEach(tag => tag.classList.toggle('idn-tag-hidden', !isExpanded));
					moreBtn.textContent = isExpanded ? 'Ringkas' : '+' + hiddenTags.length + ' lainnya';
				});
				tagsWrap.appendChild(moreBtn);
			}
		}

		// 8. Hapus paksa class 'show-more' pada daftar chapter agar bayangan hitam bawah hilang total
		const removeChapterFade = () => {
			document.querySelectorAll('.listing-chapters_wrap, .listing-chapters_wrap ul.main, .listing-chapters_wrap ul.version-chap').forEach(el => {
				el.classList.remove('show-more');
			});
		};
		removeChapterFade();
		setTimeout(removeChapterFade, 800);
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND GLOSARIUM & KOREKSI ISTILAH PEMBACA (REAL-TIME + KIRIM ADMIN)
   Berlaku di HP & PC (Mode Terang, Gelap, Putih, Sepia, AMOLED)
   ======================================================== */
add_action( 'wp_footer', 'idnoveland_glossary_correction_script', 102 );
function idnoveland_glossary_correction_script() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	$ajax_url = admin_url( 'admin-ajax.php' );
	$manga_id = get_the_ID();
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const readingContainer = document.querySelector('.reading-content');
		const bottomBar = document.getElementById('idn-bottom-bar');
		const backdrop = document.getElementById('idn-sheet-backdrop');
		if (!readingContainer || !bottomBar || !backdrop) return;

		const textTarget = readingContainer.querySelector('.text-left') || readingContainer;
		const storageKey = 'idn_glossary_rules_v1';
		const enabledKey = 'idn_glossary_enabled_v1';

		let rules = [];
		let isEnabled = true;

		try {
			const savedRules = JSON.parse(localStorage.getItem(storageKey) || '[]');
			if (Array.isArray(savedRules)) rules = savedRules;
			const savedEnabled = localStorage.getItem(enabledKey);
			if (savedEnabled !== null) isEnabled = savedEnabled === 'true';
		} catch (e) {}

		function saveState() {
			try {
				localStorage.setItem(storageKey, JSON.stringify(rules));
				localStorage.setItem(enabledKey, String(isEnabled));
			} catch (e) {}
		}

		function escapeRegExp(str) {
			return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
		}

		function restoreOriginalText() {
			textTarget.querySelectorAll('span.idn-term-replaced').forEach(span => {
				const orig = span.getAttribute('data-orig');
				if (orig !== null) {
					span.replaceWith(document.createTextNode(orig));
				}
			});
			textTarget.normalize();
		}

		function applyGlossaryRules() {
			restoreOriginalText();
			if (!isEnabled || !rules.length) return;

			const validRules = rules
				.filter(r => r && r.from && r.to && r.from.trim() !== '' && r.from.trim() !== r.to.trim())
				.sort((a, b) => b.from.length - a.from.length);

			if (!validRules.length) return;

			const pattern = new RegExp(
				validRules.map(r => '(?<![\\p{L}\\p{M}\\p{N}_])' + escapeRegExp(r.from.trim()) + '(?![\\p{L}\\p{M}\\p{N}_])').join('|'),
				'gu'
			);
			const ruleMap = new Map(validRules.map(r => [r.from.trim(), r.to.trim()]));

			const walker = document.createTreeWalker(textTarget, NodeFilter.SHOW_TEXT, {
				acceptNode: function(node) {
					if (!node.nodeValue || !node.nodeValue.trim()) return NodeFilter.FILTER_REJECT;
					const parent = node.parentElement;
					if (!parent) return NodeFilter.FILTER_REJECT;
					if (parent.closest('script, style, .idn-reader-meta, .idn-term-replaced')) {
						return NodeFilter.FILTER_REJECT;
					}
					return NodeFilter.FILTER_ACCEPT;
				}
			});

			const textNodes = [];
			let current;
			while ((current = walker.nextNode())) {
				textNodes.push(current);
			}

			textNodes.forEach(node => {
				const text = node.nodeValue;
				pattern.lastIndex = 0;
				if (!pattern.test(text)) return;

				pattern.lastIndex = 0;
				const frag = document.createDocumentFragment();
				let lastIndex = 0;
				let match;

				while ((match = pattern.exec(text)) !== null) {
					if (match.index > lastIndex) {
						frag.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
					}
					const matchedText = match[0];
					const replacement = ruleMap.get(matchedText);
					const mark = document.createElement('span');
					mark.className = 'idn-term-replaced';
					mark.setAttribute('data-orig', matchedText);
					mark.title = 'Asli: ' + matchedText;
					mark.textContent = replacement;
					frag.appendChild(mark);
					lastIndex = pattern.lastIndex;
				}

				if (lastIndex < text.length) {
					frag.appendChild(document.createTextNode(text.slice(lastIndex)));
				}

				node.parentNode.replaceChild(frag, node);
			});
		}

		// Tambah tombol "Koreksi" di Bottom Bar
		const topBtn = document.getElementById('idn-scroll-top');
		const glossaryBtn = document.createElement('button');
		glossaryBtn.type = 'button';
		glossaryBtn.className = 'idn-bar-btn';
		glossaryBtn.id = 'idn-glossary-toggle';
		glossaryBtn.innerHTML = '<span class="idn-bar-icon">✎</span><span class="idn-bar-label">Koreksi</span>';

		if (topBtn) {
			bottomBar.insertBefore(glossaryBtn, topBtn);
		} else {
			bottomBar.appendChild(glossaryBtn);
		}
		bottomBar.style.gridTemplateColumns = 'repeat(' + bottomBar.children.length + ', 1fr)';

		// Bangun Bottom Sheet Glosarium & Koreksi
		const sheet = document.createElement('div');
		sheet.className = 'idn-bottom-sheet idn-glossary-sheet';
		sheet.id = 'idn-glossary-sheet';
		sheet.setAttribute('aria-hidden', 'true');
		sheet.innerHTML = `
			<div class="idn-sheet-handle"></div>
			<div class="idn-sheet-head">
				<span class="idn-sheet-title">Glosarium & Koreksi</span>
				<div class="idn-sheet-head-actions">
					<button type="button" id="idn-glossary-toggle-active" class="idn-glossary-status-btn"></button>
					<button type="button" class="idn-sheet-close" id="idn-glossary-close" aria-label="Tutup">✕</button>
				</div>
			</div>
			<form class="idn-glossary-form" id="idn-glossary-form">
				<input type="text" id="idn-term-from" placeholder="Istilah asli (mis. Hero)" required autocomplete="off">
				<span class="idn-glossary-arrow">→</span>
				<input type="text" id="idn-term-to" placeholder="Ganti jadi (mis. Pahlawan)" required autocomplete="off">
				<button type="submit" class="idn-glossary-add-btn">Simpan</button>
			</form>
			<div class="idn-glossary-list" id="idn-glossary-list"></div>
		`;
		document.body.appendChild(sheet);

		const listEl = document.getElementById('idn-glossary-list');
		const statusBtn = document.getElementById('idn-glossary-toggle-active');
		const fromInput = document.getElementById('idn-term-from');
		const toInput = document.getElementById('idn-term-to');

		function renderGlossaryUI() {
			statusBtn.textContent = isEnabled ? 'Aktif' : 'Nonaktif';
			statusBtn.classList.toggle('is-off', !isEnabled);

			if (!rules.length) {
				listEl.innerHTML = '<div class="idn-glossary-empty">Belum ada istilah yang dikoreksi. Tambahkan istilah di atas agar otomatis berubah di teks chapter.</div>';
				return;
			}

			listEl.innerHTML = '';
			rules.forEach((rule, idx) => {
				const row = document.createElement('div');
				row.className = 'idn-glossary-item';

				const textWrap = document.createElement('span');
				textWrap.className = 'idn-glossary-pair';
				textWrap.innerHTML = '<del></del> <span>→</span> <strong></strong>';
				textWrap.querySelector('del').textContent = rule.from;
				textWrap.querySelector('strong').textContent = rule.to;

				const delBtn = document.createElement('button');
				delBtn.type = 'button';
				delBtn.className = 'idn-glossary-del';
				delBtn.title = 'Hapus koreksi';
				delBtn.textContent = 'Hapus';
				delBtn.addEventListener('click', function() {
					rules.splice(idx, 1);
					saveState();
					renderGlossaryUI();
					applyGlossaryRules();
				});

				row.appendChild(textWrap);
				row.appendChild(delBtn);
				listEl.appendChild(row);
			});
		}

		function closeGlossarySheet() {
			sheet.classList.remove('is-open');
			sheet.setAttribute('aria-hidden', 'true');
			glossaryBtn.classList.remove('is-active');
			const otherOpen = document.querySelector('.idn-bottom-sheet.is-open');
			if (!otherOpen) backdrop.classList.remove('is-open');
		}

		glossaryBtn.addEventListener('click', function(e) {
			e.stopPropagation();
			const wasOpen = sheet.classList.contains('is-open');
			document.querySelectorAll('.idn-bottom-sheet.is-open').forEach(el => {
				el.classList.remove('is-open');
				el.setAttribute('aria-hidden', 'true');
			});
			document.querySelectorAll('.idn-bar-btn.is-active').forEach(btn => btn.classList.remove('is-active'));

			if (!wasOpen) {
				sheet.classList.add('is-open');
				sheet.setAttribute('aria-hidden', 'false');
				backdrop.classList.add('is-open');
				glossaryBtn.classList.add('is-active');
				bottomBar.classList.remove('is-hidden');
			} else {
				backdrop.classList.remove('is-open');
			}
		});

		document.getElementById('idn-glossary-close').addEventListener('click', closeGlossarySheet);
		backdrop.addEventListener('click', closeGlossarySheet);
		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape') closeGlossarySheet();
		});

		statusBtn.addEventListener('click', function() {
			isEnabled = !isEnabled;
			saveState();
			renderGlossaryUI();
			applyGlossaryRules();
		});

		document.getElementById('idn-glossary-form').addEventListener('submit', function(e) {
			e.preventDefault();
			const fromVal = fromInput.value.trim();
			const toVal = toInput.value.trim();
			if (!fromVal || !toVal) return;

			// Kirim laporan koreksi ke Dashboard WP Admin SEBELUM input dikosongkan
			const chapTitle = (document.querySelector('h1, .chapter-heading, .entry-title')?.textContent || document.title || '').trim();
			const payload = new URLSearchParams();
			payload.append('action', 'idnoveland_submit_term_report');
			payload.append('from_term', fromVal);
			payload.append('to_term', toVal);
			payload.append('chapter_url', window.location.href);
			payload.append('chapter_name', chapTitle.slice(0, 140));
			payload.append('manga_id', '<?php echo absint( $manga_id ); ?>');

			fetch('<?php echo esc_url_raw( $ajax_url ); ?>', {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: payload.toString(),
				keepalive: true
			}).catch(function() {});

			const existingIdx = rules.findIndex(r => r.from === fromVal);
			if (existingIdx >= 0) {
				rules[existingIdx] = { from: fromVal, to: toVal };
			} else {
				rules.unshift({ from: fromVal, to: toVal });
			}

			fromInput.value = '';
			toInput.value = '';
			saveState();
			renderGlossaryUI();
			applyGlossaryRules();
		});

		renderGlossaryUI();
		applyGlossaryRules();
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND CATATAN & PENANDA PARAGRAF (KETUK PARAGRAF)
   Berlaku di HP & PC (Terang, Gelap, Putih, Sepia, AMOLED)
   ======================================================== */
add_action( 'wp_footer', 'idnoveland_paragraph_note_script', 103 );
function idnoveland_paragraph_note_script() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const readingContainer = document.querySelector('.reading-content');
		if (!readingContainer) return;

		const textTarget = readingContainer.querySelector('.text-left') || readingContainer;
		const paragraphs = Array.from(textTarget.querySelectorAll('p')).filter(p => (p.textContent || '').trim().length > 0);
		if (!paragraphs.length) return;

		const pageKey = 'idn_scene_notes_' + window.location.pathname.replace(/\/+$/, '');
		let savedNotes = {};
		let selectedIdx = null;
		let activeEditorIdx = null;

		try {
			savedNotes = JSON.parse(localStorage.getItem(pageKey) || '{}');
		} catch (e) {}

		function persistNotes() {
			try {
				localStorage.setItem(pageKey, JSON.stringify(savedNotes));
			} catch (e) {}
		}

		// Toast umpan balik singkat
		const toastEl = document.createElement('div');
		toastEl.className = 'idn-lp-toast';
		document.body.appendChild(toastEl);

		let toastTimer = null;
		function showToast(msg) {
			toastEl.textContent = msg;
			toastEl.classList.add('is-visible');
			clearTimeout(toastTimer);
			toastTimer = setTimeout(() => toastEl.classList.remove('is-visible'), 1800);
		}

		// Tombol mengambang saat paragraf diketuk
		const actionBar = document.createElement('div');
		actionBar.className = 'idn-p-note-trigger';
		actionBar.setAttribute('aria-hidden', 'true');
		actionBar.innerHTML = `
			<button type="button" class="idn-p-note-trigger__btn" id="idn-open-p-note">
				<span>🔖</span>
				<span id="idn-open-p-note-label">Tambah Catatan</span>
			</button>
			<button type="button" class="idn-p-note-trigger__close" id="idn-close-p-trigger" aria-label="Batal">✕</button>
		`;
		document.body.appendChild(actionBar);

		const triggerBtn = document.getElementById('idn-open-p-note');
		const triggerLabel = document.getElementById('idn-open-p-note-label');
		const closeTriggerBtn = document.getElementById('idn-close-p-trigger');

		// Panel editor catatan paragraf
		const editorBox = document.createElement('div');
		editorBox.className = 'idn-note-modal';
		editorBox.setAttribute('aria-hidden', 'true');
		editorBox.innerHTML = `
			<div class="idn-note-modal__head">
				<span id="idn-note-modal-title">Catatan Paragraf</span>
				<button type="button" id="idn-note-modal-close" aria-label="Tutup">✕</button>
			</div>
			<p class="idn-note-modal__quote" id="idn-note-modal-quote"></p>
			<textarea id="idn-note-modal-input" rows="3" placeholder="Tulis catatan pribadi untuk adegan ini (opsional)..."></textarea>
			<div class="idn-note-modal__actions">
				<button type="button" id="idn-note-modal-delete" class="idn-note-btn-danger">Hapus</button>
				<button type="button" id="idn-note-modal-save" class="idn-note-btn-primary">Simpan Catatan</button>
			</div>
		`;
		document.body.appendChild(editorBox);

		const modalTitle = document.getElementById('idn-note-modal-title');
		const modalQuote = document.getElementById('idn-note-modal-quote');
		const modalInput = document.getElementById('idn-note-modal-input');
		const modalDeleteBtn = document.getElementById('idn-note-modal-delete');

		function clearParagraphSelection() {
			selectedIdx = null;
			paragraphs.forEach(p => p.classList.remove('is-p-selected'));
			actionBar.classList.remove('is-visible');
			actionBar.setAttribute('aria-hidden', 'true');
		}

		function selectParagraph(idx) {
			if (selectedIdx === idx && actionBar.classList.contains('is-visible')) {
				clearParagraphSelection();
				return;
			}
			selectedIdx = idx;
			paragraphs.forEach((p, i) => p.classList.toggle('is-p-selected', i === idx));

			const hasExisting = Boolean(savedNotes[String(idx)]);
			triggerLabel.textContent = hasExisting ? 'Edit Catatan' : 'Tambah Catatan';
			actionBar.classList.add('is-visible');
			actionBar.setAttribute('aria-hidden', 'false');
		}

		function openNoteEditor(idx) {
			activeEditorIdx = idx;
			const p = paragraphs[idx];
			const existing = savedNotes[String(idx)];
			const cleanText = (p.innerText || '').replace(/🔖.*$/s, '').trim().replace(/\s+/g, ' ');

			modalTitle.textContent = 'Catatan Paragraf #' + (idx + 1);
			modalQuote.textContent = cleanText.length > 140 ? cleanText.slice(0, 140) + '…' : cleanText;
			modalInput.value = existing && existing.note ? existing.note : '';
			modalDeleteBtn.style.display = existing ? 'inline-flex' : 'none';

			clearParagraphSelection();
			editorBox.classList.add('is-open');
			editorBox.setAttribute('aria-hidden', 'false');
			setTimeout(() => modalInput.focus(), 60);
		}

		function closeNoteEditor() {
			activeEditorIdx = null;
			editorBox.classList.remove('is-open');
			editorBox.setAttribute('aria-hidden', 'true');
		}

		function refreshParagraphsUI() {
			paragraphs.forEach((p, idx) => {
				const entry = savedNotes[String(idx)];
				let badge = p.querySelector('.idn-scene-note-badge');

				if (entry) {
					p.classList.add('has-scene-bookmark');
					if (!badge) {
						badge = document.createElement('span');
						badge.className = 'idn-scene-note-badge';
						badge.title = 'Ketuk untuk edit catatan';
						badge.addEventListener('click', function(e) {
							e.stopPropagation();
							openNoteEditor(idx);
						});
						p.appendChild(badge);
					}
					badge.textContent = entry.note && entry.note.trim() !== ''
						? '🔖 ' + entry.note.trim()
						: '🔖 Adegan ditandai';
				} else {
					p.classList.remove('has-scene-bookmark');
					if (badge) badge.remove();
				}
			});
		}

		// Pasang deteksi ketuk pada setiap paragraf
		paragraphs.forEach((p, idx) => {
			p.classList.add('idn-scene-p');
			p.addEventListener('click', function(e) {
				if (e.target.closest('a, button, input, textarea, select, .idn-scene-note-badge')) return;
				const sel = window.getSelection ? window.getSelection().toString().trim() : '';
				if (sel.length > 0) return;

				e.stopPropagation();
				selectParagraph(idx);
			});
		});

		triggerBtn.addEventListener('click', function(e) {
			e.stopPropagation();
			if (selectedIdx !== null) {
				openNoteEditor(selectedIdx);
			}
		});

		closeTriggerBtn.addEventListener('click', function(e) {
			e.stopPropagation();
			clearParagraphSelection();
		});

		document.getElementById('idn-note-modal-save').addEventListener('click', function() {
			if (activeEditorIdx === null) return;
			const p = paragraphs[activeEditorIdx];
			const snippet = (p.innerText || '').trim().replace(/\s+/g, ' ').slice(0, 80);
			savedNotes[String(activeEditorIdx)] = {
				note: modalInput.value.trim(),
				snippet: snippet,
				updated: Date.now()
			};
			persistNotes();
			refreshParagraphsUI();
			closeNoteEditor();
			showToast('Catatan paragraf disimpan');
		});

		modalDeleteBtn.addEventListener('click', function() {
			if (activeEditorIdx === null) return;
			delete savedNotes[String(activeEditorIdx)];
			persistNotes();
			refreshParagraphsUI();
			closeNoteEditor();
			showToast('Catatan dihapus');
		});

		document.getElementById('idn-note-modal-close').addEventListener('click', closeNoteEditor);

		// Tutup tombol mengambang jika mengetuk area kosong di luar paragraf
		document.addEventListener('click', function(e) {
			if (!e.target.closest('.idn-scene-p, .idn-p-note-trigger, .idn-note-modal')) {
				clearParagraphSelection();
			}
		});

		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape') {
				clearParagraphSelection();
				closeNoteEditor();
			}
		});

		refreshParagraphsUI();
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND: HAPUS KOTAK MANGA DISCUSSION & WADAH KOSONG
   ======================================================== */
add_action( 'wp_footer', 'idnoveland_clean_discussion_box', 102 );
function idnoveland_clean_discussion_box() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		if (document.querySelector('.reading-content')) return;

		// 1. Cari heading bertuliskan "MANGA DISCUSSION" / "NOVEL DISCUSSION" dan bersihkan kotak pembungkusnya
		document.querySelectorAll('.c-blog__heading, h2, h4, .h4').forEach(el => {
			const txt = (el.textContent || '').trim().toUpperCase();
			if (txt.includes('NOVEL DISCUSSION') || txt.includes('MANGA DISCUSSION')) {
				const headingBox = el.closest('.c-blog__heading') || el;
				const parentBox = headingBox.parentElement;

				[headingBox, parentBox].forEach(target => {
					if (!target || target.id === 'comments' || target.classList.contains('comments-area')) return;
					target.style.setProperty('background', 'transparent', 'important');
					target.style.setProperty('background-color', 'transparent', 'important');
					target.style.setProperty('border', 'none', 'important');
					target.style.setProperty('border-radius', '0', 'important');
					target.style.setProperty('box-shadow', 'none', 'important');
					target.style.setProperty('padding-left', '0', 'important');
					target.style.setProperty('padding-right', '0', 'important');
				});

				headingBox.style.setProperty('border-bottom', '1px solid rgba(148, 163, 184, 0.2)', 'important');
				headingBox.style.setProperty('padding-bottom', '10px', 'important');
				headingBox.style.setProperty('margin-bottom', '14px', 'important');
			}
		});

		// 2. Sembunyikan kotak kosong sisa elemen yang dipindah di atas "Edit This Manga"
		document.querySelectorAll('.c-page__content > div, .manga-info-chapters > div, .post-content').forEach(box => {
			if (box.children.length === 0 && (box.textContent || '').trim() === '') {
				box.style.setProperty('display', 'none', 'important');
			}
		});
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND: GANTI TEKS ANTARMUKA "MANGA" MENJADI "NOVEL"
   Aman untuk URL, Post Type & CSS Bawaan Tema Madara
   ======================================================== */
add_filter( 'gettext', 'idnoveland_replace_manga_text_to_novel', 999, 3 );
add_filter( 'gettext_with_context', 'idnoveland_replace_manga_text_to_novel', 999, 3 );
function idnoveland_replace_manga_text_to_novel( $translated, $text, $domain ) {
	if ( is_admin() ) {
		return $translated;
	}

	if ( stripos( $translated, 'manga' ) !== false ) {
		$translated = preg_replace_callback( '/\bmanga(s)?\b/i', function( $matches ) {
			$word   = $matches[0];
			$plural = ! empty( $matches[1] );
			if ( ctype_upper( $word ) ) {
				return $plural ? 'NOVELS' : 'NOVEL';
			}
			if ( ctype_upper( $word[0] ) ) {
				return $plural ? 'Novels' : 'Novel';
			}
			return $plural ? 'novels' : 'novel';
		}, $translated );
	}

	return $translated;
}

// Fallback JS untuk teks yang ditulis langsung (hardcoded) oleh template Madara
add_action( 'wp_footer', 'idnoveland_replace_hardcoded_manga_labels', 103 );
function idnoveland_replace_hardcoded_manga_labels() {
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const targets = document.querySelectorAll(
			'.c-blog__heading h2, .c-blog__heading h4, .c-blog__heading .h4, .post-edit-link, a.edit-manga, .manga-discussion h2, .manga-discussion h4, .c-breadcrumb li, .widget-title'
		);

		targets.forEach(el => {
			el.childNodes.forEach(node => {
				if (node.nodeType === Node.TEXT_NODE && /manga/i.test(node.nodeValue)) {
					node.nodeValue = node.nodeValue.replace(/\bmanga(s)?\b/gi, function(match, p1) {
						if (match === match.toUpperCase()) return p1 ? 'NOVELS' : 'NOVEL';
						if (match[0] === match[0].toUpperCase()) return p1 ? 'Novels' : 'Novel';
						return p1 ? 'novels' : 'novel';
					});
				}
			});
		});
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND NOTIFIKASI & ANTREAN KOREKSI GLOSARIUM (DASHBOARD SAJA)
   Tanpa pengiriman email — langsung masuk ke WP Admin -> Novel -> Koreksi Glosarium
   ======================================================== */
add_action( 'init', 'idnoveland_register_glossary_suggestion_cpt' );
function idnoveland_register_glossary_suggestion_cpt() {
	register_post_type(
		'idn_term_report',
		array(
			'labels'          => array(
				'name'          => 'Koreksi Glosarium',
				'singular_name' => 'Usulan Koreksi',
			),
			'public'          => false,
			'show_ui'         => false,
			'capability_type' => 'post',
			'supports'        => array( 'title' ),
		)
	);
}

add_action( 'admin_menu', 'idnoveland_glossary_admin_menu' );
function idnoveland_glossary_admin_menu() {
	$pending_count = idnoveland_count_pending_term_reports();
	$badge         = $pending_count > 0 ? ' <span class="awaiting-mod count-' . intval( $pending_count ) . '"><span class="pending-count">' . intval( $pending_count ) . '</span></span>' : '';

	add_submenu_page(
		'edit.php?post_type=wp-manga',
		'Koreksi Glosarium Pembaca',
		'Koreksi Glosarium' . $badge,
		'edit_posts',
		'idnoveland-term-reports',
		'idnoveland_render_term_reports_page'
	);
}

function idnoveland_count_pending_term_reports() {
	$q = new WP_Query(
		array(
			'post_type'      => 'idn_term_report',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => '_idn_report_status',
					'value' => 'pending',
				),
			),
		)
	);
	return (int) $q->found_posts;
}

add_action( 'wp_ajax_idnoveland_submit_term_report', 'idnoveland_handle_submit_term_report' );
add_action( 'wp_ajax_nopriv_idnoveland_submit_term_report', 'idnoveland_handle_submit_term_report' );

function idnoveland_handle_submit_term_report() {
	$from_term    = isset( $_POST['from_term'] ) ? sanitize_text_field( wp_unslash( $_POST['from_term'] ) ) : '';
	$to_term      = isset( $_POST['to_term'] ) ? sanitize_text_field( wp_unslash( $_POST['to_term'] ) ) : '';
	$chapter_url  = isset( $_POST['chapter_url'] ) ? esc_url_raw( wp_unslash( $_POST['chapter_url'] ) ) : '';
	$chapter_name = isset( $_POST['chapter_name'] ) ? sanitize_text_field( wp_unslash( $_POST['chapter_name'] ) ) : '';
	$manga_id     = isset( $_POST['manga_id'] ) ? absint( $_POST['manga_id'] ) : 0;

	if ( $from_term === '' || $to_term === '' || $from_term === $to_term || mb_strlen( $from_term ) > 120 || mb_strlen( $to_term ) > 120 ) {
		wp_send_json_error( array( 'message' => 'Istilah tidak valid.' ), 400 );
	}

	// Gabungkan hitungan jika usulan pending yang identik dikirim lagi dalam 24 jam terakhir
	$recent = get_posts(
		array(
			'post_type'      => 'idn_term_report',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'date_query'     => array(
				array( 'after' => '24 hours ago' ),
			),
			'meta_query'     => array(
				'relation' => 'AND',
				array( 'key' => '_idn_from_term', 'value' => $from_term ),
				array( 'key' => '_idn_to_term', 'value' => $to_term ),
				array( 'key' => '_idn_report_status', 'value' => 'pending' ),
			),
		)
	);

	if ( ! empty( $recent ) ) {
		$current_count = (int) get_post_meta( $recent[0]->ID, '_idn_report_count', true );
		update_post_meta( $recent[0]->ID, '_idn_report_count', max( 1, $current_count ) + 1 );
		wp_send_json_success( array( 'status' => 'incremented' ) );
	}

	$current_user = wp_get_current_user();
	$sender_label = ( $current_user && $current_user->ID > 0 ) ? $current_user->display_name : 'Pembaca';

	$post_id = wp_insert_post(
		array(
			'post_type'   => 'idn_term_report',
			'post_status' => 'publish',
			'post_title'  => $from_term . ' → ' . $to_term,
		)
	);

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		wp_send_json_error( array( 'message' => 'Gagal menyimpan usulan koreksi.' ), 500 );
	}

	update_post_meta( $post_id, '_idn_from_term', $from_term );
	update_post_meta( $post_id, '_idn_to_term', $to_term );
	update_post_meta( $post_id, '_idn_chapter_url', $chapter_url );
	update_post_meta( $post_id, '_idn_chapter_name', $chapter_name );
	update_post_meta( $post_id, '_idn_manga_id', $manga_id );
	update_post_meta( $post_id, '_idn_sender', $sender_label );
	update_post_meta( $post_id, '_idn_report_status', 'pending' );
	update_post_meta( $post_id, '_idn_report_count', 1 );

	wp_send_json_success( array( 'id' => $post_id ) );
}

function idnoveland_render_term_reports_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Anda tidak memiliki izin untuk mengakses halaman ini.' );
	}

	// Tangani aksi ubah status atau hapus
	if ( isset( $_GET['idn_action'], $_GET['report_id'], $_GET['_wpnonce'] ) ) {
		$report_id = absint( $_GET['report_id'] );
		$action    = sanitize_key( wp_unslash( $_GET['idn_action'] ) );
		if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'idn_report_action_' . $report_id ) && get_post_type( $report_id ) === 'idn_term_report' ) {
			if ( in_array( $action, array( 'done', 'ignored', 'pending' ), true ) ) {
				update_post_meta( $report_id, '_idn_report_status', $action );
			} elseif ( $action === 'delete' ) {
				wp_delete_post( $report_id, true );
			}
			echo '<div class="updated notice is-dismissible"><p>Status usulan koreksi diperbarui.</p></div>';
		}
	}

	$filter_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'pending';
	$query_args    = array(
		'post_type'      => 'idn_term_report',
		'post_status'    => 'publish',
		'posts_per_page' => 50,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);

	if ( in_array( $filter_status, array( 'pending', 'done', 'ignored' ), true ) ) {
		$query_args['meta_query'] = array(
			array(
				'key'   => '_idn_report_status',
				'value' => $filter_status,
			),
		);
	}

	$reports  = get_posts( $query_args );
	$base_url = admin_url( 'edit.php?post_type=wp-manga&page=idnoveland-term-reports' );
	?>
	<div class="wrap">
		<h1>Koreksi Glosarium dari Pembaca</h1>
		<p>Daftar istilah yang dikoreksi pembaca saat membaca. Anda bisa membuka chapter terkait lalu mengedit teksnya langsung di editor chapter.</p>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'pending', $base_url ) ); ?>" class="<?php echo $filter_status === 'pending' ? 'current' : ''; ?>">Menunggu Koreksi</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'done', $base_url ) ); ?>" class="<?php echo $filter_status === 'done' ? 'current' : ''; ?>">Sudah Dikoreksi</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'ignored', $base_url ) ); ?>" class="<?php echo $filter_status === 'ignored' ? 'current' : ''; ?>">Diabaikan</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'all', $base_url ) ); ?>" class="<?php echo $filter_status === 'all' ? 'current' : ''; ?>">Semua</a></li>
		</ul>

		<table class="widefat striped" style="margin-top:12px;">
			<thead>
				<tr>
					<th>Istilah Asli</th>
					<th>Usulan Ganti</th>
					<th>Chapter / Tautan</th>
					<th>Pengirim</th>
					<th>Jumlah</th>
					<th>Waktu</th>
					<th>Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $reports ) ) : ?>
					<tr><td colspan="7">Belum ada usulan koreksi pada kategori ini.</td></tr>
				<?php else : ?>
					<?php foreach ( $reports as $rep ) :
						$from_t   = get_post_meta( $rep->ID, '_idn_from_term', true );
						$to_t     = get_post_meta( $rep->ID, '_idn_to_term', true );
						$chap_url = get_post_meta( $rep->ID, '_idn_chapter_url', true );
						$chap_nm  = get_post_meta( $rep->ID, '_idn_chapter_name', true );
						$manga_id = (int) get_post_meta( $rep->ID, '_idn_manga_id', true );
						$sender_t = get_post_meta( $rep->ID, '_idn_sender', true ) ?: 'Pembaca';
						$count_t  = (int) get_post_meta( $rep->ID, '_idn_report_count', true );
						$status_t = get_post_meta( $rep->ID, '_idn_report_status', true ) ?: 'pending';
						$edit_url = $manga_id ? get_edit_post_link( $manga_id ) : '';
						?>
						<tr>
							<td><code><?php echo esc_html( $from_t ); ?></code></td>
							<td><strong><?php echo esc_html( $to_t ); ?></strong></td>
							<td>
								<?php if ( $chap_url ) : ?>
									<a href="<?php echo esc_url( $chap_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $chap_nm ?: 'Buka Chapter' ); ?></a>
								<?php else : ?>
									<span><?php echo esc_html( $chap_nm ?: '-' ); ?></span>
								<?php endif; ?>
								<?php if ( $edit_url ) : ?>
									<br><a href="<?php echo esc_url( $edit_url ); ?>">Edit Novel di WP</a>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $sender_t ); ?></td>
							<td><?php echo max( 1, $count_t ); ?>x</td>
							<td><?php echo esc_html( get_the_date( 'd M Y H:i', $rep ) ); ?></td>
							<td>
								<?php if ( $status_t !== 'done' ) : ?>
									<a class="button button-small button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'status' => $filter_status, 'idn_action' => 'done', 'report_id' => $rep->ID ), $base_url ), 'idn_report_action_' . $rep->ID ) ); ?>">Tandai Dikoreksi</a>
								<?php endif; ?>
								<?php if ( $status_t !== 'ignored' ) : ?>
									<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'status' => $filter_status, 'idn_action' => 'ignored', 'report_id' => $rep->ID ), $base_url ), 'idn_report_action_' . $rep->ID ) ); ?>">Abaikan</a>
								<?php endif; ?>
								<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'status' => $filter_status, 'idn_action' => 'delete', 'report_id' => $rep->ID ), $base_url ), 'idn_report_action_' . $rep->ID ) ); ?>" onclick="return confirm('Hapus usulan ini?');">Hapus</a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/* ========================================================
   IDNOVELAND APP HEADER, COMMAND SEARCH & MOBILE TAB BAR
   Berlaku di HP & PC (Mode Terang & Mode Gelap)
   ======================================================== */
add_action( 'wp_ajax_idnoveland_cmd_search', 'idnoveland_handle_cmd_search' );
add_action( 'wp_ajax_nopriv_idnoveland_cmd_search', 'idnoveland_handle_cmd_search' );
function idnoveland_handle_cmd_search() {
	global $wpdb;
	$keyword = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	if ( mb_strlen( $keyword ) < 2 ) {
		wp_send_json_success( array() );
	}

	$args  = array(
		'post_type'      => 'wp-manga',
		'post_status'    => 'publish',
		'posts_per_page' => 8,
		's'              => $keyword,
	);
	$query = new WP_Query( $args );

	// Jika hasil judul utama sedikit, cari juga di judul alternatif
	$found_ids = wp_list_pluck( $query->posts, 'ID' );
	if ( count( $found_ids ) < 5 ) {
		$alt_query = new WP_Query( array(
			'post_type'      => 'wp-manga',
			'post_status'    => 'publish',
			'posts_per_page' => 8 - count( $found_ids ),
			'post__not_in'   => $found_ids,
			'meta_query'     => array(
				array(
					'key'     => '_wp_manga_alternative',
					'value'   => $keyword,
					'compare' => 'LIKE',
				),
			),
		) );
		$posts     = array_merge( $query->posts, $alt_query->posts );
	} else {
		$posts = $query->posts;
	}

	$table   = $wpdb->prefix . 'manga_chapters';
	$has_tbl = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
	$results = array();

	foreach ( $posts as $p ) {
		$pid    = $p->ID;
		$cover  = get_the_post_thumbnail_url( $pid, 'medium' );
		$status = get_post_meta( $pid, '_wp_manga_status', true );
		$st_lbl = ( $status === 'end' ) ? 'Tamat' : ( ( $status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
		$genres = wp_get_post_terms( $pid, 'wp-manga-genre', array( 'fields' => 'names', 'number' => 2 ) );

		$latest_ch = '';
		if ( $has_tbl ) {
			$ch_name = $wpdb->get_var(
				$wpdb->prepare( "SELECT chapter_name FROM {$table} WHERE post_id = %d ORDER BY chapter_id DESC LIMIT 1", $pid )
			);
			if ( $ch_name ) {
				$latest_ch = $ch_name;
			}
		}

		$results[] = array(
			'id'     => $pid,
			'title'  => get_the_title( $pid ),
			'url'    => get_permalink( $pid ),
			'cover'  => $cover ? $cover : '',
			'status' => $st_lbl,
			'genres' => is_array( $genres ) ? implode( ' • ', $genres ) : '',
			'latest' => $latest_ch,
		);
	}

	wp_send_json_success( $results );
}

add_action( 'wp_footer', 'idnoveland_app_header_and_search_ui', 95 );
function idnoveland_app_header_and_search_ui() {
	$home_url    = home_url( '/' );
	$catalog_url = get_post_type_archive_link( 'wp-manga' );
	if ( ! $catalog_url ) {
		$catalog_url = home_url( '/novel/' );
	}
	$bookmark_url = home_url( '/user-settings/?tab=rak' );
	$account_url  = home_url( '/user-settings/?tab=akun' );
	$ajax_url     = admin_url( 'admin-ajax.php' );
	$is_logged_in = is_user_logged_in();
	$current_user = $is_logged_in ? wp_get_current_user() : null;
	$avatar_url   = $is_logged_in ? get_avatar_url( $current_user->ID, array( 'size' => 64 ) ) : '';

	$site_name   = get_bloginfo( 'name' );
	$custom_logo = '';
	$opts        = get_option( 'madara_options', array() );
	if ( ! empty( $opts['logo_image']['url'] ) ) {
		$custom_logo = $opts['logo_image']['url'];
	}

	$top_genres = get_terms( array(
		'taxonomy'   => 'wp-manga-genre',
		'hide_empty' => true,
		'number'     => 8,
		'orderby'    => 'count',
		'order'      => 'DESC',
	) );

	$req_uri      = $_SERVER['REQUEST_URI'] ?? '';
	$active_tab   = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
	$is_user_page = ( strpos( $req_uri, 'user-settings' ) !== false );
	$is_home      = is_front_page() || is_home();
	$is_catalog   = is_post_type_archive( 'wp-manga' ) || is_tax( array( 'wp-manga-genre', 'wp-manga-tag', 'wp-manga-author', 'wp-manga-artist', 'wp-manga-release' ) );
	$is_account   = $is_user_page && ( $active_tab === 'akun' || $active_tab === 'account' );
	$is_bookmark  = $is_user_page && ! $is_account;
	?>
	<!-- 1. SINGLE-ROW STICKY GLASS APP HEADER -->
	<header id="idn-app-header" class="idn-app-header">
		<div class="idn-app-header__inner">
			<div class="idn-app-header__left">
				<a href="<?php echo esc_url( $home_url ); ?>" class="idn-app-brand" aria-label="<?php echo esc_attr( $site_name ); ?>">
					<?php if ( $custom_logo ) : ?>
						<img src="<?php echo esc_url( $custom_logo ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" class="idn-app-brand__logo">
					<?php else : ?>
						<span class="idn-app-brand__mark">IDN</span>
						<span class="idn-app-brand__text"><?php echo esc_html( $site_name ); ?></span>
					<?php endif; ?>
				</a>

				<nav class="idn-app-nav" aria-label="Navigasi Utama">
					<a href="<?php echo esc_url( $home_url ); ?>" class="idn-app-nav__link <?php echo $is_home ? 'is-active' : ''; ?>">Beranda</a>
					<a href="<?php echo esc_url( $catalog_url ); ?>" class="idn-app-nav__link <?php echo $is_catalog ? 'is-active' : ''; ?>">Jelajah</a>
					<a href="<?php echo esc_url( $bookmark_url ); ?>" class="idn-app-nav__link <?php echo $is_bookmark ? 'is-active' : ''; ?>">Rak Buku</a>
				</nav>
			</div>

			<div class="idn-app-header__right">
				<button type="button" id="idn-open-cmd-search" class="idn-search-trigger" aria-label="Cari novel">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
					<span class="idn-search-trigger__placeholder">Cari judul novel...</span>
					<kbd class="idn-search-trigger__kbd">Ctrl K</kbd>
				</button>

				<button type="button" id="idn-theme-toggle-btn" class="idn-icon-btn" title="Ganti Mode Gelap / Terang" aria-label="Ganti Mode Warna">
					<svg class="idn-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
					<svg class="idn-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
				</button>

				<?php if ( $is_logged_in ) : ?>
					<a href="<?php echo esc_url( $account_url ); ?>" class="idn-user-chip <?php echo $is_account ? 'is-active' : ''; ?>" title="Pengaturan Akun">
						<img src="<?php echo esc_url( $avatar_url ); ?>" alt="<?php echo esc_attr( $current_user->display_name ); ?>">
						<span><?php echo esc_html( $current_user->display_name ); ?></span>
					</a>
				<?php else : ?>
					<button type="button" id="idn-header-login-btn" class="idn-login-pill">Masuk</button>
				<?php endif; ?>
			</div>
		</div>
	</header>

	<!-- 2. COMMAND SEARCH MODAL OVERLAY -->
	<div id="idn-cmd-modal" class="idn-cmd-modal" aria-hidden="true">
		<div class="idn-cmd-backdrop" data-close-cmd="1"></div>
		<div class="idn-cmd-dialog" role="dialog" aria-modal="true" aria-label="Pencarian Novel">
			<div class="idn-cmd-input-wrap">
				<svg class="idn-cmd-search-ico" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
				<input type="search" id="idn-cmd-input" placeholder="Ketik judul novel atau nama alternatif..." autocomplete="off">
				<button type="button" id="idn-cmd-clear" class="idn-cmd-clear" hidden>Hapus</button>
				<button type="button" class="idn-cmd-esc" data-close-cmd="1">ESC</button>
			</div>

			<div class="idn-cmd-body" id="idn-cmd-body">
				<div id="idn-cmd-discover" class="idn-cmd-discover">
					<div id="idn-cmd-recent-wrap" class="idn-cmd-section" hidden>
						<div class="idn-cmd-section__head">
							<span>Pencarian Terakhir</span>
							<button type="button" id="idn-cmd-clear-history">Bersihkan</button>
						</div>
						<div id="idn-cmd-recent-list" class="idn-cmd-chips"></div>
					</div>

					<?php if ( ! empty( $top_genres ) && ! is_wp_error( $top_genres ) ) : ?>
					<div class="idn-cmd-section">
						<div class="idn-cmd-section__head">
							<span>Jelajahi Genre Populer</span>
						</div>
						<div class="idn-cmd-chips">
							<?php foreach ( $top_genres as $tg ) : ?>
								<a href="<?php echo esc_url( get_term_link( $tg ) ); ?>" class="idn-cmd-chip">
									<?php echo esc_html( $tg->name ); ?>
								</a>
							<?php endforeach; ?>
						</div>
					</div>
					<?php endif; ?>
				</div>

				<div id="idn-cmd-results" class="idn-cmd-results" hidden></div>
			</div>
		</div>
	</div>

	<!-- 3. MOBILE APP BOTTOM TAB BAR (Otomatis hilang di halaman baca chapter) -->
	<nav id="idn-app-tabbar" class="idn-app-tabbar" aria-label="Menu Bawah Aplikasi">
		<a href="<?php echo esc_url( $home_url ); ?>" class="idn-tabbar-item <?php echo $is_home ? 'is-active' : ''; ?>">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
			<span>Beranda</span>
		</a>
		<a href="<?php echo esc_url( $catalog_url ); ?>" class="idn-tabbar-item <?php echo $is_catalog ? 'is-active' : ''; ?>">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>
			<span>Jelajah</span>
		</a>
		<a href="<?php echo esc_url( $bookmark_url ); ?>" class="idn-tabbar-item <?php echo $is_bookmark ? 'is-active' : ''; ?>">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z"/></svg>
			<span>Rak Buku</span>
		</a>
		<?php if ( $is_logged_in ) : ?>
			<a href="<?php echo esc_url( $account_url ); ?>" class="idn-tabbar-item <?php echo $is_account ? 'is-active' : ''; ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
				<span>Akun</span>
			</a>
		<?php else : ?>
			<button type="button" id="idn-tabbar-login-btn" class="idn-tabbar-item">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
				<span>Masuk</span>
			</button>
		<?php endif; ?>
	</nav>

	<script>
	document.addEventListener('DOMContentLoaded', function() {
		document.body.classList.add('idn-has-app-header');

		const isReaderPage = !!document.querySelector('.reading-content');
		const tabBar = document.getElementById('idn-app-tabbar');
		if (isReaderPage && tabBar) {
			tabBar.remove();
		}

		const appHeader = document.getElementById('idn-app-header');
		window.addEventListener('scroll', function() {
			if (!appHeader) return;
			appHeader.classList.toggle('is-scrolled', window.scrollY > 12);
		}, { passive: true });

		const themeBtn = document.getElementById('idn-theme-toggle-btn');
		if (themeBtn) {
			themeBtn.addEventListener('click', function() {
				const nativeSwitch = document.querySelector('.c-switch-mode, #switch-mode, a.switch-mode, .wp-manga-switch-mode');
				if (nativeSwitch) {
					nativeSwitch.click();
				} else {
					document.body.classList.toggle('text-ui-light');
					const isDark = document.body.classList.contains('text-ui-light');
					document.cookie = 'wpmanga-reading-contrast=' + (isDark ? 'dark' : 'light') + '; path=/; max-age=31536000';
				}
			});
		}

		const triggerLogin = function() {
			const nativeLogin = document.querySelector('[data-target="#form-login"], a[href="#form-login"], .c-modal_item a');
			if (nativeLogin) {
				nativeLogin.click();
			} else {
				window.location.href = '<?php echo esc_url( wp_login_url( home_url( '/' ) ) ); ?>';
			}
		};
		const headerLoginBtn = document.getElementById('idn-header-login-btn');
		const tabbarLoginBtn = document.getElementById('idn-tabbar-login-btn');
		if (headerLoginBtn) headerLoginBtn.addEventListener('click', triggerLogin);
		if (tabbarLoginBtn) tabbarLoginBtn.addEventListener('click', triggerLogin);

		const modal = document.getElementById('idn-cmd-modal');
		const openBtn = document.getElementById('idn-open-cmd-search');
		const input = document.getElementById('idn-cmd-input');
		const clearBtn = document.getElementById('idn-cmd-clear');
		const discoverBox = document.getElementById('idn-cmd-discover');
		const resultsBox = document.getElementById('idn-cmd-results');
		const recentWrap = document.getElementById('idn-cmd-recent-wrap');
		const recentList = document.getElementById('idn-cmd-recent-list');
		const clearHistBtn = document.getElementById('idn-cmd-clear-history');
		const HISTORY_KEY = 'idn_cmd_search_history_v1';
		let debounceTimer = null;

		const getHistory = () => {
			try { return JSON.parse(localStorage.getItem(HISTORY_KEY) || '[]'); } catch (e) { return []; }
		};
		const saveHistory = (term) => {
			const clean = term.trim();
			if (clean.length < 2) return;
			let list = getHistory().filter(item => item.toLowerCase() !== clean.toLowerCase());
			list.unshift(clean);
			if (list.length > 6) list = list.slice(0, 6);
			try { localStorage.setItem(HISTORY_KEY, JSON.stringify(list)); } catch (e) {}
		};
		const renderHistory = () => {
			const list = getHistory();
			if (!list.length) {
				recentWrap.hidden = true;
				return;
			}
			recentWrap.hidden = false;
			recentList.innerHTML = '';
			list.forEach(term => {
				const btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'idn-cmd-chip is-history';
				btn.textContent = term;
				btn.addEventListener('click', () => {
					input.value = term;
					input.dispatchEvent(new Event('input'));
				});
				recentList.appendChild(btn);
			});
		};

		const openModal = () => {
			renderHistory();
			modal.classList.add('is-open');
			modal.setAttribute('aria-hidden', 'false');
			document.body.style.overflow = 'hidden';
			setTimeout(() => input.focus(), 40);
		};
		const closeModal = () => {
			modal.classList.remove('is-open');
			modal.setAttribute('aria-hidden', 'true');
			document.body.style.overflow = '';
		};

		if (openBtn) openBtn.addEventListener('click', openModal);
		modal.querySelectorAll('[data-close-cmd="1"]').forEach(el => el.addEventListener('click', closeModal));

		document.addEventListener('keydown', (e) => {
			if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
				e.preventDefault();
				modal.classList.contains('is-open') ? closeModal() : openModal();
			} else if (e.key === 'Escape' && modal.classList.contains('is-open')) {
				closeModal();
			}
		});

		if (clearHistBtn) {
			clearHistBtn.addEventListener('click', () => {
				localStorage.removeItem(HISTORY_KEY);
				renderHistory();
			});
		}

		clearBtn.addEventListener('click', () => {
			input.value = '';
			clearBtn.hidden = true;
			resultsBox.hidden = true;
			discoverBox.hidden = false;
			input.focus();
		});

		const escHtml = (str) => String(str || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

		input.addEventListener('input', () => {
			const q = input.value.trim();
			clearBtn.hidden = q.length === 0;
			clearTimeout(debounceTimer);

			if (q.length < 2) {
				resultsBox.hidden = true;
				discoverBox.hidden = false;
				return;
			}

			discoverBox.hidden = true;
			resultsBox.hidden = false;
			resultsBox.innerHTML = '<div class="idn-cmd-state">Mencari novel...</div>';

			debounceTimer = setTimeout(() => {
				fetch('<?php echo esc_url( $ajax_url ); ?>?action=idnoveland_cmd_search&q=' + encodeURIComponent(q))
					.then(r => r.json())
					.then(res => {
						const items = (res && res.success && Array.isArray(res.data)) ? res.data : [];
						if (!items.length) {
							resultsBox.innerHTML = '<div class="idn-cmd-state">Tidak ditemukan novel untuk "<strong>' + escHtml(q) + '</strong>"</div>';
							return;
						}
						resultsBox.innerHTML = items.map(item => `
							<a href="${escHtml(item.url)}" class="idn-cmd-item" data-search-term="${escHtml(q)}">
								<div class="idn-cmd-item__cover">
									${item.cover ? `<img src="${escHtml(item.cover)}" alt="" loading="lazy">` : '<span>IDN</span>'}
								</div>
								<div class="idn-cmd-item__meta">
									<div class="idn-cmd-item__title">${escHtml(item.title)}</div>
									<div class="idn-cmd-item__sub">
										<span class="idn-cmd-badge ${item.status === 'Tamat' ? 'is-done' : ''}">${escHtml(item.status)}</span>
										${item.genres ? `<span>${escHtml(item.genres)}</span>` : ''}
									</div>
									${item.latest ? `<div class="idn-cmd-item__ch">Terbaru: ${escHtml(item.latest)}</div>` : ''}
								</div>
							</a>
						`).join('');

						resultsBox.querySelectorAll('.idn-cmd-item').forEach(link => {
							link.addEventListener('click', () => saveHistory(link.dataset.searchTerm || q));
						});
					})
					.catch(() => {
						resultsBox.innerHTML = '<div class="idn-cmd-state">Gagal memuat hasil. Coba lagi.</div>';
					});
			}, 260);
		});
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND RAK BUKU MODERN: RIWAYAT BACA, BOOKMARK & PENANDA ADEGAN
   Berlaku di HP & PC (Mode Terang & Mode Gelap)
   ======================================================== */

// 1. Endpoint AJAX untuk mengambil total chapter, progres %, dan link "Lanjut Chapter Berikutnya"
add_action( 'wp_ajax_idnoveland_bookshelf_progress', 'idnoveland_handle_bookshelf_progress' );
add_action( 'wp_ajax_nopriv_idnoveland_bookshelf_progress', 'idnoveland_handle_bookshelf_progress' );
function idnoveland_handle_bookshelf_progress() {
	global $wpdb;
	$raw_slugs = isset( $_POST['slugs'] ) ? wp_unslash( $_POST['slugs'] ) : '[]';
	$slugs     = json_decode( $raw_slugs, true );

	if ( ! is_array( $slugs ) || empty( $slugs ) ) {
		wp_send_json_success( array() );
	}

	$slugs   = array_slice( array_unique( array_map( 'sanitize_title', $slugs ) ), 0, 30 );
	$table   = $wpdb->prefix . 'manga_chapters';
	$has_tbl = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
	$output  = array();

	foreach ( $slugs as $slug ) {
		if ( empty( $slug ) ) {
			continue;
		}
		$post = get_page_by_path( $slug, OBJECT, 'wp-manga' );
		if ( ! $post || $post->post_status !== 'publish' ) {
			continue;
		}

		$pid       = $post->ID;
		$novel_url = get_permalink( $pid );
		$cover     = get_the_post_thumbnail_url( $pid, 'medium' );
		$status    = get_post_meta( $pid, '_wp_manga_status', true );
		$st_lbl    = ( $status === 'end' ) ? 'Tamat' : ( ( $status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );

		$chapters = array();
		if ( $has_tbl ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT chapter_id, chapter_name, chapter_slug FROM {$table} WHERE post_id = %d ORDER BY chapter_id ASC",
					$pid
				)
			);
			if ( $rows ) {
				foreach ( $rows as $r ) {
					$chapters[] = array(
						'name' => $r->chapter_name,
						'slug' => $r->chapter_slug,
						'url'  => trailingslashit( $novel_url ) . $r->chapter_slug . '/',
					);
				}
			}
		}

		$output[ $slug ] = array(
			'id'       => $pid,
			'slug'     => $slug,
			'title'    => get_the_title( $pid ),
			'url'      => $novel_url,
			'cover'    => $cover ? $cover : '',
			'status'   => $st_lbl,
			'total'    => count( $chapters ),
			'chapters' => $chapters,
		);
	}

	wp_send_json_success( $output );
}

// 2. Perekam progres baca kaya metadata saat pembaca membuka halaman chapter
add_action( 'wp_footer', 'idnoveland_track_rich_reading_progress', 96 );
function idnoveland_track_rich_reading_progress() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	$novel_id    = get_the_ID();
	$novel_slug  = get_post_field( 'post_name', $novel_id );
	$novel_title = get_the_title( $novel_id );
	$novel_url   = get_permalink( $novel_id );
	$cover_url   = get_the_post_thumbnail_url( $novel_id, 'medium' );
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		if (!document.querySelector('.reading-content')) return;

		const novelSlug = <?php echo wp_json_encode( $novel_slug ); ?>;
		const novelTitle = <?php echo wp_json_encode( $novel_title ); ?>;
		const novelUrl = <?php echo wp_json_encode( $novel_url ); ?>;
		const coverUrl = <?php echo wp_json_encode( $cover_url ? $cover_url : '' ); ?>;

		const chHeading = document.querySelector('#chapter-heading, .c-breadcrumb .active');
		const chTitle = chHeading ? chHeading.textContent.trim() : document.title.split('-')[0].trim();
		const chUrl = window.location.href.split('#')[0];
		const pathParts = window.location.pathname.replace(/^\/+|\/+$/g, '').split('/');
		const chSlug = pathParts.length >= 3 ? pathParts[pathParts.length - 1] : '';

		try {
			const progKey = 'idn_novel_progress_v1';
			const progMap = JSON.parse(localStorage.getItem(progKey) || '{}');
			progMap[novelSlug] = {
				slug: novelSlug,
				title: novelTitle,
				novelUrl: novelUrl,
				cover: coverUrl,
				chapterTitle: chTitle,
				chapterSlug: chSlug,
				chapterUrl: chUrl,
				updatedAt: Date.now()
			};
			localStorage.setItem(progKey, JSON.stringify(progMap));

			const metaKey = 'idn_chapter_meta_v1';
			const metaMap = JSON.parse(localStorage.getItem(metaKey) || '{}');
			const cleanPath = window.location.pathname.replace(/\/+$/, '');
			metaMap[cleanPath] = {
				novelTitle: novelTitle,
				chapterTitle: chTitle,
				chapterUrl: chUrl
			};
			localStorage.setItem(metaKey, JSON.stringify(metaMap));
		} catch (e) {}
	});
	</script>
	<?php
}

// 3. Render Antarmuka Rak Buku & Akun Modern pada halaman /user-settings/
add_action( 'wp_footer', 'idnoveland_modern_bookshelf_ui', 97 );
function idnoveland_modern_bookshelf_ui() {
	$req_uri = $_SERVER['REQUEST_URI'] ?? '';
	if ( strpos( $req_uri, 'user-settings' ) === false ) {
		return;
	}

	$is_logged_in = is_user_logged_in();
	$current_user = $is_logged_in ? wp_get_current_user() : null;
	$avatar_url   = $is_logged_in ? get_avatar_url( $current_user->ID, array( 'size' => 96 ) ) : '';
	$ajax_url     = admin_url( 'admin-ajax.php' );
	$catalog_url  = get_post_type_archive_link( 'wp-manga' ) ?: home_url( '/novel/' );
	$logout_url   = wp_logout_url( home_url( '/' ) );
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const isLoggedIn = <?php echo $is_logged_in ? 'true' : 'false'; ?>;
		const ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
		const catalogUrl = <?php echo wp_json_encode( $catalog_url ); ?>;
		const logoutUrl = <?php echo wp_json_encode( $logout_url ); ?>;
		const userName = <?php echo wp_json_encode( $is_logged_in ? $current_user->display_name : 'Pembaca Tamu' ); ?>;
		const userAvatar = <?php echo wp_json_encode( $avatar_url ); ?>;

		document.body.classList.add('idn-bookshelf-page');

		const mainHost = document.querySelector('.c-page-content .container, .site-content .container, #main-content');
		if (!mainHost) return;

		const nativeBookmarks = [];
		const bmRows = document.querySelectorAll('#bookmark table tbody tr, .tab-pane#bookmark tr, .list-bookmark .bookmark-item');
		bmRows.forEach(row => {
			if (row.querySelector('th')) return;
			const links = row.querySelectorAll('a[href]');
			let titleLink = null;
			let chLink = null;
			links.forEach(a => {
				const href = a.getAttribute('href') || '';
				if (href.includes('/novel/') || href.includes('/manga/')) {
					if (!titleLink && a.textContent.trim().length > 1) {
						titleLink = a;
					} else if (titleLink && a !== titleLink && !a.classList.contains('wp-manga-delete-bookmark')) {
						chLink = a;
					}
				}
			});
			const img = row.querySelector('img');
			const delBtn = row.querySelector('.wp-manga-delete-bookmark, a[data-post], .action a');
			if (titleLink) {
				nativeBookmarks.push({
					title: titleLink.textContent.trim(),
					url: titleLink.href,
					cover: img ? (img.getAttribute('data-src') || img.src) : '',
					latestCh: chLink ? chLink.textContent.trim() : '',
					latestUrl: chLink ? chLink.href : titleLink.href,
					delEl: delBtn
				});
			}
		});

		const legacyWrapper = mainHost.querySelector('.row, .c-page__content');
		if (legacyWrapper) {
			legacyWrapper.classList.add('idn-legacy-settings-host');
		}

		const app = document.createElement('div');
		app.id = 'idn-bookshelf-app';
		app.className = 'idn-bookshelf-app';
		app.innerHTML = `
			<section class="idn-bs-hero">
				<div class="idn-bs-hero__profile">
					${userAvatar
						? `<img src="${userAvatar}" alt="" class="idn-bs-avatar">`
						: `<div class="idn-bs-avatar idn-bs-avatar--guest">IDN</div>`
					}
					<div>
						<span class="idn-bs-eyebrow">${isLoggedIn ? 'Rak Buku & Akun' : 'Mode Pembaca Lokal'}</span>
						<h1 class="idn-bs-heading">${userName}</h1>
						<p class="idn-bs-sub">${isLoggedIn
							? 'Riwayat baca, bookmark akun, kutipan adegan, dan pengaturan profil Anda.'
							: 'Riwayat baca & penanda adegan tersimpan otomatis di perangkat ini tanpa perlu login.'
						}</p>
					</div>
				</div>
				<div class="idn-bs-stats">
					<div class="idn-bs-stat">
						<strong id="idn-stat-history">0</strong>
						<span>Riwayat</span>
					</div>
					<div class="idn-bs-stat">
						<strong id="idn-stat-bookmark">${nativeBookmarks.length}</strong>
						<span>Bookmark</span>
					</div>
					<div class="idn-bs-stat">
						<strong id="idn-stat-notes">0</strong>
						<span>Adegan</span>
					</div>
				</div>
			</section>

			<nav class="idn-bs-tabs" role="tablist">
				<button type="button" class="idn-bs-tab is-active" data-bs-tab="history">Riwayat Baca</button>
				<button type="button" class="idn-bs-tab" data-bs-tab="bookmark">Bookmark (${nativeBookmarks.length})</button>
				<button type="button" class="idn-bs-tab" data-bs-tab="scenes">Penanda Adegan</button>
				${isLoggedIn ? `<button type="button" class="idn-bs-tab" data-bs-tab="account">Pengaturan Akun</button>` : ''}
			</nav>

			<div class="idn-bs-panels">
				<section id="idn-panel-history" class="idn-bs-panel is-active">
					<div class="idn-bs-toolbar">
						<span class="idn-bs-toolbar__hint">Progres baca disinkronkan otomatis dari perangkat ini</span>
						<button type="button" id="idn-clear-all-history" class="idn-bs-ghost-danger" hidden>Hapus Semua Riwayat</button>
					</div>
					<div id="idn-history-list" class="idn-history-grid">
						<div class="idn-bs-loading">Memuat riwayat baca Anda...</div>
					</div>
				</section>

				<section id="idn-panel-bookmark" class="idn-bs-panel">
					<div id="idn-bookmark-list"></div>
				</section>

				<section id="idn-panel-scenes" class="idn-bs-panel">
					<div id="idn-scenes-list" class="idn-scenes-grid"></div>
				</section>

				${isLoggedIn ? `
				<section id="idn-panel-account" class="idn-bs-panel">
					<div id="idn-account-slot" class="idn-account-card"></div>
				</section>` : ''}
			</div>
		`;

		mainHost.insertBefore(app, mainHost.firstChild);

		if (isLoggedIn) {
			const accSlot = document.getElementById('idn-account-slot');
			const accForm = document.querySelector('#account-settings, .tab-pane#account, form#form-user-settings');
			if (accSlot) {
				if (accForm) {
					accSlot.appendChild(accForm);
				} else {
					accSlot.innerHTML = '<p class="idn-bs-empty-text">Pengaturan profil menggunakan akun WordPress Anda.</p>';
				}
				const logoutWrap = document.createElement('div');
				logoutWrap.style.cssText = 'margin-top:20px;padding-top:16px;border-top:1px solid rgba(148,163,184,0.2);display:flex;justify-content:flex-end;';
				logoutWrap.innerHTML = '<a href="' + logoutUrl + '" class="idn-bs-ghost-danger" style="text-decoration:none;padding:8px 16px;font-size:13px;">Keluar dari Akun</a>';
				accSlot.appendChild(logoutWrap);
			}
		}

		const tabs = app.querySelectorAll('.idn-bs-tab');
		const panels = app.querySelectorAll('.idn-bs-panel');
		const activateTab = (tabName) => {
			tabs.forEach(t => t.classList.toggle('is-active', t.dataset.bsTab === tabName));
			panels.forEach(p => p.classList.toggle('is-active', p.id === 'idn-panel-' + tabName));

			const isAcc = (tabName === 'account');
			document.querySelectorAll('.idn-app-nav__link[href*="tab=rak"], .idn-tabbar-item[href*="tab=rak"]').forEach(el => {
				el.classList.toggle('is-active', !isAcc);
			});
			document.querySelectorAll('.idn-user-chip, .idn-tabbar-item[href*="tab=akun"]').forEach(el => {
				el.classList.toggle('is-active', isAcc);
			});
		};
		tabs.forEach(t => t.addEventListener('click', () => activateTab(t.dataset.bsTab)));

		const urlParams = new URLSearchParams(window.location.search);
		const reqTab = urlParams.get('tab');
		if ((reqTab === 'akun' || reqTab === 'account') && isLoggedIn) {
			activateTab('account');
		} else if (reqTab === 'bookmark' && isLoggedIn && nativeBookmarks.length > 0) {
			activateTab('bookmark');
		} else if (reqTab === 'scenes') {
			activateTab('scenes');
		} else {
			activateTab('history');
		}

		const esc = (s) => String(s || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
		const timeAgo = (ts) => {
			if (!ts) return 'Baru saja';
			const diff = Math.max(1, Math.floor((Date.now() - ts) / 60000));
			if (diff < 60) return diff + ' menit lalu';
			const hrs = Math.floor(diff / 60);
			if (hrs < 24) return hrs + ' jam lalu';
			return Math.floor(hrs / 24) + ' hari lalu';
		};

		const renderHistory = () => {
			const listEl = document.getElementById('idn-history-list');
			const clearAllBtn = document.getElementById('idn-clear-all-history');
			const statEl = document.getElementById('idn-stat-history');

			let progMap = {};
			let legacyPaths = [];
			try {
				progMap = JSON.parse(localStorage.getItem('idn_novel_progress_v1') || '{}');
				legacyPaths = JSON.parse(localStorage.getItem('idn_read_chapters') || '[]');
			} catch (e) {}

			legacyPaths.forEach((p, idx) => {
				const parts = p.replace(/^\/+|\/+$/g, '').split('/');
				if (parts.length >= 3 && (parts[0] === 'novel' || parts[0] === 'manga')) {
					const nSlug = parts[1];
					const cSlug = parts[parts.length - 1];
					if (!progMap[nSlug]) {
						progMap[nSlug] = {
							slug: nSlug,
							title: nSlug.replace(/-/g, ' ').replace(/\b\w/g, l => l.toUpperCase()),
							novelUrl: window.location.origin + '/' + parts[0] + '/' + nSlug + '/',
							cover: '',
							chapterTitle: cSlug.replace(/-/g, ' ').replace(/\b\w/g, l => l.toUpperCase()),
							chapterSlug: cSlug,
							chapterUrl: window.location.origin + p + '/',
							updatedAt: Date.now() - ((legacyPaths.length - idx) * 60000)
						};
					}
				}
			});

			const entries = Object.values(progMap).sort((a, b) => (b.updatedAt || 0) - (a.updatedAt || 0));
			statEl.textContent = entries.length;

			if (!entries.length) {
				clearAllBtn.hidden = true;
				listEl.innerHTML = `
					<div class="idn-bs-empty">
						<h3>Belum ada riwayat baca</h3>
						<p>Novel dan chapter yang Anda baca akan otomatis tercatat di sini lengkap dengan progres bacanya.</p>
						<a href="${esc(catalogUrl)}" class="idn-bs-cta">Mulai Jelajahi Novel</a>
					</div>
				`;
				return;
			}

			clearAllBtn.hidden = false;
			clearAllBtn.onclick = () => {
				if (confirm('Hapus seluruh riwayat baca di perangkat ini?')) {
					localStorage.removeItem('idn_novel_progress_v1');
					localStorage.removeItem('idn_read_chapters');
					renderHistory();
				}
			};

			const formData = new URLSearchParams();
			formData.append('action', 'idnoveland_bookshelf_progress');
			formData.append('slugs', JSON.stringify(entries.map(e => e.slug)));

			fetch(ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: formData.toString()
			})
			.then(r => r.json())
			.then(res => {
				const meta = (res && res.success && res.data) ? res.data : {};
				listEl.innerHTML = entries.map(item => {
					const srv = meta[item.slug] || null;
					const title = srv ? srv.title : item.title;
					const cover = (srv && srv.cover) ? srv.cover : item.cover;
					const novelUrl = srv ? srv.url : item.novelUrl;

					let currentIdx = 1;
					let totalCh = srv ? srv.total : 0;
					let nextBtnLabel = 'Lanjut Baca';
					let nextBtnUrl = item.chapterUrl;
					let currentChLabel = item.chapterTitle;

					if (srv && Array.isArray(srv.chapters) && srv.chapters.length > 0) {
						const foundIdx = srv.chapters.findIndex(c => c.slug === item.chapterSlug);
						if (foundIdx !== -1) {
							currentIdx = foundIdx + 1;
							currentChLabel = srv.chapters[foundIdx].name;
							if (foundIdx + 1 < srv.chapters.length) {
								const nextCh = srv.chapters[foundIdx + 1];
								nextBtnLabel = 'Lanjut ' + nextCh.name;
								nextBtnUrl = nextCh.url;
							} else {
								nextBtnLabel = 'Baca Ulang Chapter Terakhir';
								nextBtnUrl = srv.chapters[foundIdx].url;
							}
						} else {
							const latest = srv.chapters[srv.chapters.length - 1];
							nextBtnLabel = 'Lanjut ' + latest.name;
							nextBtnUrl = latest.url;
						}
					}

					const pct = totalCh > 0 ? Math.min(100, Math.max(4, Math.round((currentIdx / totalCh) * 100))) : 0;
					const progText = totalCh > 0
						? `Chapter ${currentIdx} dari ${totalCh} • ${pct}%`
						: `Terakhir: ${currentChLabel}`;

					return `
						<article class="idn-hist-card">
							<a href="${esc(novelUrl)}" class="idn-hist-card__cover">
								${cover ? `<img src="${esc(cover)}" alt="" loading="lazy">` : `<span>IDN</span>`}
							</a>
							<div class="idn-hist-card__body">
								<div class="idn-hist-card__top">
									<h3 class="idn-hist-card__title">
										<a href="${esc(novelUrl)}">${esc(title)}</a>
									</h3>
									<button type="button" class="idn-hist-del" data-del-slug="${esc(item.slug)}" title="Hapus dari riwayat">✕</button>
								</div>
								<div class="idn-hist-card__last">Terakhir dibaca: <strong>${esc(currentChLabel)}</strong></div>
								<div class="idn-hist-prog">
									<div class="idn-hist-prog__bar"><span style="width:${pct}%"></span></div>
									<div class="idn-hist-prog__meta">
										<span>${esc(progText)}</span>
										<span>${timeAgo(item.updatedAt)}</span>
									</div>
								</div>
								<div class="idn-hist-card__actions">
									<a href="${esc(nextBtnUrl)}" class="idn-bs-btn-primary">${esc(nextBtnLabel)}</a>
									<a href="${esc(novelUrl)}" class="idn-bs-btn-secondary">Detail</a>
								</div>
							</div>
						</article>
					`;
				}).join('');

				listEl.querySelectorAll('.idn-hist-del').forEach(btn => {
					btn.addEventListener('click', () => {
						const slug = btn.dataset.delSlug;
						delete progMap[slug];
						localStorage.setItem('idn_novel_progress_v1', JSON.stringify(progMap));
						const filteredLegacy = legacyPaths.filter(p => !p.includes('/' + slug + '/'));
						localStorage.setItem('idn_read_chapters', JSON.stringify(filteredLegacy));
						renderHistory();
					});
				});
			});
		};

		const renderBookmarks = () => {
			const bmHost = document.getElementById('idn-bookmark-list');
			if (!isLoggedIn) {
				bmHost.innerHTML = `
					<div class="idn-bs-empty">
						<h3>Masuk untuk melihat Bookmark Akun</h3>
						<p>Simpan novel favorit ke akun Anda agar bisa diakses dari HP maupun laptop kapan saja.</p>
						<button type="button" id="idn-bs-login-trigger" class="idn-bs-cta">Masuk / Daftar Akun</button>
					</div>
				`;
				const loginTrigger = document.getElementById('idn-bs-login-trigger');
				if (loginTrigger) {
					loginTrigger.addEventListener('click', () => {
						const nativeLogin = document.querySelector('[data-target="#form-login"], a[href="#form-login"], #idn-header-login-btn');
						if (nativeLogin) nativeLogin.click();
					});
				}
				return;
			}

			if (!nativeBookmarks.length) {
				bmHost.innerHTML = `
					<div class="idn-bs-empty">
						<h3>Rak bookmark masih kosong</h3>
						<p>Tekan tombol <strong>Bookmark</strong> di halaman info novel mana saja untuk menyimpannya di sini.</p>
						<a href="${esc(catalogUrl)}" class="idn-bs-cta">Cari Novel Favorit</a>
					</div>
				`;
				return;
			}

			bmHost.innerHTML = `<div class="idn-bm-grid">` + nativeBookmarks.map((bm, idx) => `
				<article class="idn-bm-card" data-bm-idx="${idx}">
					<div class="idn-bm-card__thumb">
						<a href="${esc(bm.url)}">
							${bm.cover ? `<img src="${esc(bm.cover)}" alt="" loading="lazy">` : `<span>IDN</span>`}
						</a>
						${bm.delEl ? `<button type="button" class="idn-bm-remove" data-bm-del="${idx}" title="Hapus Bookmark">✕</button>` : ''}
					</div>
					<div class="idn-bm-card__body">
						<h3 class="idn-bm-card__title"><a href="${esc(bm.url)}">${esc(bm.title)}</a></h3>
						${bm.latestCh ? `<a href="${esc(bm.latestUrl)}" class="idn-bm-card__ch">${esc(bm.latestCh)}</a>` : ''}
					</div>
				</article>
			`).join('') + `</div>`;

			bmHost.querySelectorAll('.idn-bm-remove').forEach(btn => {
				btn.addEventListener('click', () => {
					const i = parseInt(btn.dataset.bmDel, 10);
					const item = nativeBookmarks[i];
					if (item && item.delEl) {
						item.delEl.click();
						const card = bmHost.querySelector(`.idn-bm-card[data-bm-idx="${i}"]`);
						if (card) card.remove();
					}
				});
			});
		};

		const renderScenes = () => {
			const sceneHost = document.getElementById('idn-scenes-list');
			const statNotes = document.getElementById('idn-stat-notes');
			let metaMap = {};
			try { metaMap = JSON.parse(localStorage.getItem('idn_chapter_meta_v1') || '{}'); } catch (e) {}

			const collected = [];
			for (let i = 0; i < localStorage.length; i++) {
				const k = localStorage.key(i);
				if (!k || !k.startsWith('idn_scene_notes_')) continue;
				const path = k.replace('idn_scene_notes_', '').replace(/\/+$/, '');
				try {
					const raw = JSON.parse(localStorage.getItem(k) || '{}');
					const entries = Array.isArray(raw) ? raw.map((v, idx) => [idx, v]) : Object.entries(raw);
					entries.forEach(([pIdx, val]) => {
						if (!val) return;
						const noteText = typeof val === 'string' ? val : (val.note || val.text || '');
						const excerptText = typeof val === 'object' ? (val.excerpt || val.quote || val.snippet || '') : '';
						if (!noteText && !excerptText) return;

						const meta = metaMap[path] || {};
						const parts = path.replace(/^\/+|\/+$/g, '').split('/');
						const fallbackNovel = parts[1] ? parts[1].replace(/-/g, ' ').replace(/\b\w/g, l => l.toUpperCase()) : 'Novel';
						const fallbackCh = parts[parts.length - 1] ? parts[parts.length - 1].replace(/-/g, ' ').replace(/\b\w/g, l => l.toUpperCase()) : 'Chapter';

						collected.push({
							storageKey: k,
							entryKey: pIdx,
							novelTitle: meta.novelTitle || fallbackNovel,
							chapterTitle: meta.chapterTitle || fallbackCh,
							chapterUrl: meta.chapterUrl || (window.location.origin + path + '/'),
							excerpt: excerptText,
							note: noteText,
							time: (typeof val === 'object' && val.time) ? val.time : 0
						});
					});
				} catch (e) {}
			}

			statNotes.textContent = collected.length;

			if (!collected.length) {
				sceneHost.innerHTML = `
					<div class="idn-bs-empty">
						<h3>Belum ada adegan yang ditandai</h3>
						<p>Saat membaca chapter, ketuk paragraf favorit Anda lalu pilih <strong>Tambah Catatan</strong> untuk menyimpannya di sini.</p>
					</div>
				`;
				return;
			}

			sceneHost.innerHTML = collected.map((sc, idx) => `
				<article class="idn-scene-card">
					<div class="idn-scene-card__head">
						<div>
							<span class="idn-scene-card__novel">${esc(sc.novelTitle)}</span>
							<h4 class="idn-scene-card__ch">${esc(sc.chapterTitle)}</h4>
						</div>
						<button type="button" class="idn-scene-del" data-sc-idx="${idx}" title="Hapus catatan">✕</button>
					</div>
					${sc.excerpt ? `<blockquote class="idn-scene-card__quote">"${esc(sc.excerpt)}"</blockquote>` : ''}
					<p class="idn-scene-card__note">${esc(sc.note)}</p>
					<div class="idn-scene-card__foot">
						<a href="${esc(sc.chapterUrl)}" class="idn-scene-card__link">Buka Chapter Terkait &rarr;</a>
					</div>
				</article>
			`).join('');

			sceneHost.querySelectorAll('.idn-scene-del').forEach(btn => {
				btn.addEventListener('click', () => {
					const item = collected[parseInt(btn.dataset.scIdx, 10)];
					if (!item) return;
					try {
						const data = JSON.parse(localStorage.getItem(item.storageKey) || '{}');
						if (Array.isArray(data)) {
							data.splice(Number(item.entryKey), 1);
						} else {
							delete data[item.entryKey];
						}
						const isEmpty = Array.isArray(data) ? data.length === 0 : Object.keys(data).length === 0;
						if (isEmpty) {
							localStorage.removeItem(item.storageKey);
						} else {
							localStorage.setItem(item.storageKey, JSON.stringify(data));
						}
					} catch (e) {}
					renderScenes();
				});
			});
		};

		renderHistory();
		renderBookmarks();
		renderScenes();
	});
	</script>
	<?php
}

/* ========================================================
   IDNOVELAND PROFIL AUTHOR & PENERJEMAH KUSTOM
   Menangani /manga-author/... dan /manga-artist/...
   ======================================================== */
add_action( 'template_redirect', 'idnoveland_render_custom_creator_profile' );
function idnoveland_render_custom_creator_profile() {
	if ( ! is_tax( array( 'wp-manga-author', 'wp-manga-artist' ) ) ) {
		return;
	}

	global $wpdb, $wp_query;
	$term = get_queried_object();
	if ( ! $term || is_wp_error( $term ) ) {
		return;
	}

	$is_artist = ( $term->taxonomy === 'wp-manga-artist' );
	$role_lbl  = $is_artist ? 'Penerjemah / Ilustrator' : 'Penulis / Author';
	$paged     = max( 1, get_query_var( 'paged' ), get_query_var( 'page' ) );

	// Hitung total chapter dari seluruh karya kreator ini
	$all_ids = get_posts( array(
		'post_type'      => 'wp-manga',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'tax_query'      => array(
			array(
				'taxonomy' => $term->taxonomy,
				'field'    => 'term_id',
				'terms'    => $term->term_id,
			),
		),
	) );

	$total_novels   = count( $all_ids );
	$total_chapters = 0;
	$table          = $wpdb->prefix . 'manga_chapters';
	if ( ! empty( $all_ids ) && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
		$placeholders   = implode( ',', array_fill( 0, count( $all_ids ), '%d' ) );
		$total_chapters = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE post_id IN ({$placeholders})", ...$all_ids )
		);
	}

	// Buat inisial nama (maks 2 huruf)
	$words    = preg_split( '/\s+/', trim( $term->name ) );
	$initials = '';
	foreach ( array_slice( $words, 0, 2 ) as $w ) {
		$initials .= mb_strtoupper( mb_substr( $w, 0, 1 ) );
	}
	if ( $initials === '' ) {
		$initials = 'IDN';
	}

	// Helper chapter terbaru per kartu
	$get_chapters = function( $post_id ) use ( $wpdb, $table ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT chapter_name, chapter_slug, date FROM {$table} WHERE post_id = %d ORDER BY chapter_id DESC LIMIT 2",
				$post_id
			)
		);
	};

	get_header();
	?>
	<main id="idn-creator-profile" class="idn-home-wrap">
		<div class="idn-container">

			<section class="idn-creator-hero">
				<div class="idn-creator-hero__left">
					<div class="idn-creator-avatar" aria-hidden="true"><?php echo esc_html( $initials ); ?></div>
					<div class="idn-creator-meta">
						<span class="idn-creator-badge"><?php echo esc_html( $role_lbl ); ?></span>
						<h1 class="idn-creator-name"><?php echo esc_html( $term->name ); ?></h1>
						<?php if ( ! empty( $term->description ) ) : ?>
							<p class="idn-creator-bio"><?php echo esc_html( wp_strip_all_tags( $term->description ) ); ?></p>
						<?php else : ?>
							<p class="idn-creator-bio">Daftar lengkap seri novel dan terjemahan karya <?php echo esc_html( $term->name ); ?> di Idnoveland.</p>
						<?php endif; ?>
					</div>
				</div>

				<div class="idn-creator-stats">
					<div class="idn-creator-stat">
						<strong><?php echo esc_html( number_format_i18n( $total_novels ) ); ?></strong>
						<span>Judul Novel</span>
					</div>
					<div class="idn-creator-stat">
						<strong><?php echo esc_html( number_format_i18n( $total_chapters ) ); ?></strong>
						<span>Total Chapter</span>
					</div>
				</div>
			</section>

			<section class="idn-section">
				<div class="idn-section__head">
					<div>
						<h2 class="idn-section__title">Karya oleh <?php echo esc_html( $term->name ); ?></h2>
						<p class="idn-section__sub">Menampilkan <?php echo esc_html( $total_novels ); ?> seri terdaftar</p>
					</div>
					<a href="<?php echo esc_url( get_post_type_archive_link( 'wp-manga' ) ?: home_url( '/novel/' ) ); ?>" class="idn-section__all">
						Semua Katalog &rarr;
					</a>
				</div>

				<?php if ( have_posts() ) : ?>
					<div class="idn-novel-grid">
						<?php while ( have_posts() ) : the_post();
							$nid      = get_the_ID();
							$cover    = get_the_post_thumbnail_url( $nid, 'full' );
							$status   = get_post_meta( $nid, '_wp_manga_status', true );
							$badge    = ( $status === 'end' ) ? 'Tamat' : ( ( $status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
							$b_class  = ( $status === 'end' ) ? 'is-completed' : 'is-ongoing';
							$n_url    = get_permalink( $nid );
							$chapters = $get_chapters( $nid );
						?>
						<article class="idn-card">
							<a href="<?php echo esc_url( $n_url ); ?>" class="idn-card__thumb">
								<?php if ( $cover ) : ?>
									<img src="<?php echo esc_url( $cover ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy">
								<?php endif; ?>
								<span class="idn-card__badge <?php echo esc_attr( $b_class ); ?>">
									<?php echo esc_html( $badge ); ?>
								</span>
							</a>
							<div class="idn-card__body">
								<h3 class="idn-card__title">
									<a href="<?php echo esc_url( $n_url ); ?>"><?php the_title(); ?></a>
								</h3>
								<div class="idn-card__chapters">
									<?php if ( ! empty( $chapters ) ) : ?>
										<?php foreach ( $chapters as $ch ) :
											$ch_url = trailingslashit( $n_url ) . $ch->chapter_slug . '/';
											$t_diff = human_time_diff( strtotime( $ch->date ), current_time( 'timestamp' ) );
										?>
										<a href="<?php echo esc_url( $ch_url ); ?>" class="idn-ch-pill">
											<span class="idn-ch-pill__name"><?php echo esc_html( $ch->chapter_name ); ?></span>
											<span class="idn-ch-pill__time"><?php echo esc_html( $t_diff ); ?></span>
										</a>
										<?php endforeach; ?>
									<?php else : ?>
										<a href="<?php echo esc_url( $n_url ); ?>" class="idn-ch-pill">
											<span class="idn-ch-pill__name">Baca Novel</span>
										</a>
									<?php endif; ?>
								</div>
							</div>
						</article>
						<?php endwhile; ?>
					</div>

					<?php if ( $wp_query->max_num_pages > 1 ) : ?>
					<div class="idn-pagination">
						<?php
						echo paginate_links( array(
							'total'     => $wp_query->max_num_pages,
							'current'   => $paged,
							'mid_size'  => 1,
							'prev_text' => '&lsaquo; Sebelumnya',
							'next_text' => 'Berikutnya &rsaquo;',
						) );
						?>
					</div>
					<?php endif; ?>
				<?php else : ?>
					<div class="idn-empty-box">
						<p>Belum ada novel yang diterbitkan oleh <?php echo esc_html( $term->name ); ?>.</p>
					</div>
				<?php endif; ?>
			</section>

		</div>
	</main>
	<?php
	get_footer();
	exit;
}

/* ========================================================
   IDNOVELAND FITUR LAPOR KESALAHAN & INKONSISTENSI CHAPTER
   - Ketuk Paragraf, Blok Teks, & Tombol Akhir Chapter
   - Mode Bidik Paragraf + Auto-Scroll & Sorot Lokasi untuk Admin
   - Dashboard WP Admin -> Novel -> Laporan Chapter (Tahan Cache)
   ======================================================== */

// 1. Registrasi Custom Post Type tersembunyi untuk menyimpan laporan chapter
add_action( 'init', 'idnoveland_register_chapter_report_cpt' );
function idnoveland_register_chapter_report_cpt() {
	register_post_type(
		'idn_chap_report',
		array(
			'labels'          => array(
				'name'          => 'Laporan Chapter',
				'singular_name' => 'Laporan Chapter',
			),
			'public'          => false,
			'show_ui'         => false,
			'capability_type' => 'post',
			'supports'        => array( 'title' ),
		)
	);
}

// 2. Daftar kategori masalah resmi
function idnoveland_chapter_report_categories() {
	return array(
		'character_name' => 'Nama Karakter Berubah',
		'term_mismatch'  => 'Istilah / Skill Tidak Konsisten',
		'mistranslation' => 'Salah Terjemah / Makna Aneh',
		'typo'           => 'Typo / Ejaan',
		'missing_raw'    => 'Teks Terpotong / Duplikat / Raw',
		'other'          => 'Lainnya',
	);
}

// 3. Hitung laporan berstatus menunggu (pending)
function idnoveland_count_pending_chapter_reports() {
	$q = new WP_Query(
		array(
			'post_type'      => 'idn_chap_report',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'   => '_idn_cr_status',
					'value' => 'pending',
				),
			),
		)
	);
	return (int) $q->found_posts;
}

// 4. Tambah Submenu WP Admin -> Novel -> Laporan Chapter + Badge Notifikasi
add_action( 'admin_menu', 'idnoveland_chapter_report_admin_menu' );
function idnoveland_chapter_report_admin_menu() {
	$pending = idnoveland_count_pending_chapter_reports();
	$badge   = $pending > 0
		? ' <span class="awaiting-mod count-' . intval( $pending ) . '"><span class="pending-count">' . intval( $pending ) . '</span></span>'
		: '';

	add_submenu_page(
		'edit.php?post_type=wp-manga',
		'Laporan Kesalahan Chapter',
		'Laporan Chapter' . $badge,
		'edit_posts',
		'idnoveland-chapter-reports',
		'idnoveland_render_chapter_reports_page'
	);
}

// 5. Endpoint AJAX Publik (Tahan LiteSpeed Cache + Rate Limit Anti-Spam)
add_action( 'wp_ajax_idnoveland_submit_chapter_report', 'idnoveland_handle_submit_chapter_report' );
add_action( 'wp_ajax_nopriv_idnoveland_submit_chapter_report', 'idnoveland_handle_submit_chapter_report' );

function idnoveland_handle_submit_chapter_report() {
	$categories   = idnoveland_chapter_report_categories();
	$category     = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : 'other';
	$wrong_text   = isset( $_POST['wrong_text'] ) ? sanitize_text_field( wp_unslash( $_POST['wrong_text'] ) ) : '';
	$suggest_text = isset( $_POST['suggest_text'] ) ? sanitize_text_field( wp_unslash( $_POST['suggest_text'] ) ) : '';
	$note         = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
	$context      = isset( $_POST['context'] ) ? sanitize_textarea_field( wp_unslash( $_POST['context'] ) ) : '';
	$para_index   = isset( $_POST['para_index'] ) ? absint( $_POST['para_index'] ) : 0;
	$para_total   = isset( $_POST['para_total'] ) ? absint( $_POST['para_total'] ) : 0;
	$scroll_pct   = isset( $_POST['scroll_pct'] ) ? min( 100, max( 0, absint( $_POST['scroll_pct'] ) ) ) : 0;
	$chapter_url  = isset( $_POST['chapter_url'] ) ? esc_url_raw( wp_unslash( $_POST['chapter_url'] ) ) : '';
	$chapter_name = isset( $_POST['chapter_name'] ) ? sanitize_text_field( wp_unslash( $_POST['chapter_name'] ) ) : '';
	$novel_title  = isset( $_POST['novel_title'] ) ? sanitize_text_field( wp_unslash( $_POST['novel_title'] ) ) : '';
	$manga_id     = isset( $_POST['manga_id'] ) ? absint( $_POST['manga_id'] ) : 0;
	$honeypot     = isset( $_POST['website_hp'] ) ? trim( (string) wp_unslash( $_POST['website_hp'] ) ) : '';

	// Tolak bot yang mengisi kolom honeypot tersembunyi
	if ( $honeypot !== '' ) {
		wp_send_json_success( array( 'status' => 'ok' ) );
	}

	if ( ! isset( $categories[ $category ] ) ) {
		$category = 'other';
	}

	// Validasi minimal ada teks bermasalah, usulan, atau keterangan
	if ( $wrong_text === '' && $suggest_text === '' && $note === '' ) {
		wp_send_json_error( array( 'message' => 'Mohon isi teks yang salah atau penjelasan masalahnya.' ), 400 );
	}

	// Batasi panjang teks agar database tetap bersih
	$wrong_text   = mb_substr( $wrong_text, 0, 260 );
	$suggest_text = mb_substr( $suggest_text, 0, 260 );
	$note         = mb_substr( $note, 0, 800 );
	$context      = mb_substr( $context, 0, 700 );
	$chapter_name = mb_substr( $chapter_name, 0, 180 );
	$novel_title  = mb_substr( $novel_title, 0, 180 );

	if ( $novel_title === '' && $manga_id > 0 ) {
		$novel_title = get_the_title( $manga_id );
	}

	// Bersihkan parameter query sementara pada URL chapter
	if ( $chapter_url !== '' ) {
		$chapter_url = remove_query_arg( array( 'idn_goto_p', 'idn_hl' ), $chapter_url );
	}

	// Rate limit ringan: maksimal 10 laporan per 10 menit per IP
	$client_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
	$rate_key  = 'idn_cr_rl_' . md5( $client_ip );
	$rate_cnt  = (int) get_transient( $rate_key );
	if ( $rate_cnt >= 10 && ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Terlalu banyak laporan dalam waktu singkat. Coba lagi beberapa menit lagi.' ), 429 );
	}
	set_transient( $rate_key, $rate_cnt + 1, 10 * MINUTE_IN_SECONDS );

	// Fingerprint untuk menggabungkan laporan identik pada paragraf & chapter yang sama
	$fingerprint = md5( strtolower( $chapter_url . '|' . $para_index . '|' . $category . '|' . $wrong_text ) );

	$existing = get_posts(
		array(
			'post_type'      => 'idn_chap_report',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_query'     => array(
				'relation' => 'AND',
				array( 'key' => '_idn_cr_fingerprint', 'value' => $fingerprint ),
				array( 'key' => '_idn_cr_status', 'value' => 'pending' ),
			),
		)
	);

	if ( ! empty( $existing ) ) {
		$rep_id = $existing[0]->ID;
		$cnt    = (int) get_post_meta( $rep_id, '_idn_cr_count', true );
		update_post_meta( $rep_id, '_idn_cr_count', max( 1, $cnt ) + 1 );

		// Jika pelapor baru menambahkan usulan/catatan yang sebelumnya kosong, lengkapi datanya
		if ( $suggest_text !== '' && get_post_meta( $rep_id, '_idn_cr_suggest_text', true ) === '' ) {
			update_post_meta( $rep_id, '_idn_cr_suggest_text', $suggest_text );
		}
		if ( $note !== '' ) {
			$old_note = (string) get_post_meta( $rep_id, '_idn_cr_note', true );
			if ( $old_note === '' ) {
				update_post_meta( $rep_id, '_idn_cr_note', $note );
			} elseif ( mb_stripos( $old_note, $note ) === false && mb_strlen( $old_note ) < 1200 ) {
				update_post_meta( $rep_id, '_idn_cr_note', $old_note . "\n— Tambahan pelapor: " . $note );
			}
		}

		wp_send_json_success(
			array(
				'status'  => 'merged',
				'message' => 'Laporan serupa sudah ada dan prioritasnya ditingkatkan. Terima kasih!',
			)
		);
	}

	$current_user = wp_get_current_user();
	$sender_label = ( $current_user && $current_user->ID > 0 ) ? $current_user->display_name : 'Pembaca';

	$title_snippet = $wrong_text !== '' ? $wrong_text : mb_substr( $note, 0, 50 );
	$post_title    = sprintf(
		'[%s] %s%s',
		$categories[ $category ],
		$para_index > 0 ? 'P#' . $para_index . ' — ' : '',
		$title_snippet
	);

	$post_id = wp_insert_post(
		array(
			'post_type'   => 'idn_chap_report',
			'post_status' => 'publish',
			'post_title'  => $post_title,
		)
	);

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		wp_send_json_error( array( 'message' => 'Gagal menyimpan laporan ke server.' ), 500 );
	}

	update_post_meta( $post_id, '_idn_cr_category', $category );
	update_post_meta( $post_id, '_idn_cr_wrong_text', $wrong_text );
	update_post_meta( $post_id, '_idn_cr_suggest_text', $suggest_text );
	update_post_meta( $post_id, '_idn_cr_note', $note );
	update_post_meta( $post_id, '_idn_cr_context', $context );
	update_post_meta( $post_id, '_idn_cr_para_index', $para_index );
	update_post_meta( $post_id, '_idn_cr_para_total', $para_total );
	update_post_meta( $post_id, '_idn_cr_scroll_pct', $scroll_pct );
	update_post_meta( $post_id, '_idn_cr_chapter_url', $chapter_url );
	update_post_meta( $post_id, '_idn_cr_chapter_name', $chapter_name );
	update_post_meta( $post_id, '_idn_cr_novel_title', $novel_title );
	update_post_meta( $post_id, '_idn_cr_manga_id', $manga_id );
	update_post_meta( $post_id, '_idn_cr_sender', $sender_label );
	update_post_meta( $post_id, '_idn_cr_status', 'pending' );
	update_post_meta( $post_id, '_idn_cr_count', 1 );
	update_post_meta( $post_id, '_idn_cr_fingerprint', $fingerprint );

	wp_send_json_success(
		array(
			'id'      => $post_id,
			'status'  => 'created',
			'message' => 'Laporan terkirim ke penerjemah. Terima kasih sudah membantu!',
		)
	);
}

// Helper: Sorot teks bermasalah di dalam cuplikan konteks pada tabel admin
function idnoveland_highlight_report_context( $context, $needle ) {
	$safe_context = esc_html( $context );
	if ( $needle === '' ) {
		return $safe_context;
	}
	$safe_needle = esc_html( $needle );
	$pattern     = '/' . preg_quote( $safe_needle, '/' ) . '/iu';
	return preg_replace( $pattern, '<mark class="idn-cr-admin-hl">$0</mark>', $safe_context, 3 );
}

// 6. Halaman Dashboard WP Admin -> Novel -> Laporan Chapter
function idnoveland_render_chapter_reports_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Anda tidak memiliki izin untuk mengakses halaman ini.' );
	}

	$categories = idnoveland_chapter_report_categories();
	$base_url   = admin_url( 'edit.php?post_type=wp-manga&page=idnoveland-chapter-reports' );

	// Tangani aksi tunggal (ubah status / hapus)
	if ( isset( $_GET['idn_cr_action'], $_GET['report_id'], $_GET['_wpnonce'] ) ) {
		$report_id = absint( $_GET['report_id'] );
		$action    = sanitize_key( wp_unslash( $_GET['idn_cr_action'] ) );
		if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'idn_cr_act_' . $report_id ) && get_post_type( $report_id ) === 'idn_chap_report' ) {
			if ( in_array( $action, array( 'pending', 'in_progress', 'done', 'ignored' ), true ) ) {
				update_post_meta( $report_id, '_idn_cr_status', $action );
				echo '<div class="updated notice is-dismissible"><p>Status laporan berhasil diperbarui.</p></div>';
			} elseif ( $action === 'delete' ) {
				wp_delete_post( $report_id, true );
				echo '<div class="updated notice is-dismissible"><p>Laporan berhasil dihapus.</p></div>';
			}
		}
	}

	// Tangani aksi massal (bulk actions)
	if ( isset( $_POST['idn_cr_bulk_nonce'], $_POST['idn_cr_bulk_action'], $_POST['report_ids'] ) && is_array( $_POST['report_ids'] ) ) {
		if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['idn_cr_bulk_nonce'] ) ), 'idn_cr_bulk_action' ) ) {
			$bulk_act = sanitize_key( wp_unslash( $_POST['idn_cr_bulk_action'] ) );
			$ids      = array_map( 'absint', wp_unslash( $_POST['report_ids'] ) );
			$affected = 0;
			foreach ( $ids as $rid ) {
				if ( get_post_type( $rid ) !== 'idn_chap_report' ) {
					continue;
				}
				if ( in_array( $bulk_act, array( 'done', 'in_progress', 'ignored', 'pending' ), true ) ) {
					update_post_meta( $rid, '_idn_cr_status', $bulk_act );
					$affected++;
				} elseif ( $bulk_act === 'delete' ) {
					wp_delete_post( $rid, true );
					$affected++;
				}
			}
			if ( $affected > 0 ) {
				echo '<div class="updated notice is-dismissible"><p>' . intval( $affected ) . ' laporan berhasil diperbarui.</p></div>';
			}
		}
	}

	// Filter aktif
	$filter_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'pending';
	$filter_cat    = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
	$filter_manga  = isset( $_GET['manga_id'] ) ? absint( $_GET['manga_id'] ) : 0;
	$search_kw     = isset( $_GET['s_cr'] ) ? sanitize_text_field( wp_unslash( $_GET['s_cr'] ) ) : '';

	// Hitung statistik ringkas + daftar novel yang punya laporan
	$all_ids = get_posts(
		array(
			'post_type'      => 'idn_chap_report',
			'post_status'    => 'publish',
			'posts_per_page' => 500,
			'fields'         => 'ids',
		)
	);

	$counts        = array( 'pending' => 0, 'in_progress' => 0, 'done' => 0, 'ignored' => 0, 'all' => count( $all_ids ) );
	$inconsist_cnt = 0;
	$novel_options = array();

	foreach ( $all_ids as $aid ) {
		$st  = get_post_meta( $aid, '_idn_cr_status', true ) ?: 'pending';
		$cat = get_post_meta( $aid, '_idn_cr_category', true );
		$mid = (int) get_post_meta( $aid, '_idn_cr_manga_id', true );
		$nt  = get_post_meta( $aid, '_idn_cr_novel_title', true );

		if ( isset( $counts[ $st ] ) ) {
			$counts[ $st ]++;
		}
		if ( $st === 'pending' && in_array( $cat, array( 'character_name', 'term_mismatch' ), true ) ) {
			$inconsist_cnt++;
		}
		if ( $mid > 0 ) {
			$novel_options[ $mid ] = $nt ?: get_the_title( $mid );
		}
	}
	asort( $novel_options );

	// Query laporan sesuai filter
	$meta_query = array( 'relation' => 'AND' );
	if ( in_array( $filter_status, array( 'pending', 'in_progress', 'done', 'ignored' ), true ) ) {
		$meta_query[] = array( 'key' => '_idn_cr_status', 'value' => $filter_status );
	}
	if ( $filter_cat !== '' && isset( $categories[ $filter_cat ] ) ) {
		$meta_query[] = array( 'key' => '_idn_cr_category', 'value' => $filter_cat );
	}
	if ( $filter_manga > 0 ) {
		$meta_query[] = array( 'key' => '_idn_cr_manga_id', 'value' => $filter_manga );
	}

	$query_args = array(
		'post_type'      => 'idn_chap_report',
		'post_status'    => 'publish',
		'posts_per_page' => 60,
		'orderby'        => 'date',
		'order'          => 'DESC',
	);
	if ( count( $meta_query ) > 1 ) {
		$query_args['meta_query'] = $meta_query;
	}

	$reports = get_posts( $query_args );

	// Filter pencarian teks manual lintas meta (salah, usulan, konteks, catatan, chapter)
	if ( $search_kw !== '' && ! empty( $reports ) ) {
		$kw_lower = mb_strtolower( $search_kw );
		$reports  = array_filter(
			$reports,
			function ( $rep ) use ( $kw_lower ) {
				$haystack = implode(
					' ',
					array(
						$rep->post_title,
						get_post_meta( $rep->ID, '_idn_cr_wrong_text', true ),
						get_post_meta( $rep->ID, '_idn_cr_suggest_text', true ),
						get_post_meta( $rep->ID, '_idn_cr_note', true ),
						get_post_meta( $rep->ID, '_idn_cr_context', true ),
						get_post_meta( $rep->ID, '_idn_cr_chapter_name', true ),
						get_post_meta( $rep->ID, '_idn_cr_novel_title', true ),
					)
				);
				return mb_stripos( $haystack, $kw_lower ) !== false;
			}
		);
	}

	$status_labels = array(
		'pending'     => 'Menunggu',
		'in_progress' => 'Diproses',
		'done'        => 'Selesai',
		'ignored'     => 'Diabaikan',
	);

	$cat_colors = array(
		'character_name' => '#b91c1c',
		'term_mismatch'  => '#b45309',
		'mistranslation' => '#6d28d9',
		'typo'           => '#0369a1',
		'missing_raw'    => '#be123c',
		'other'          => '#475569',
	);
	?>
	<div class="wrap idn-cr-admin-wrap">
		<h1>Laporan Kesalahan & Inkonsistensi Chapter</h1>
		<p>Klik <strong>Buka &amp; Sorot</strong> untuk langsung meluncur ke paragraf bermasalah di chapter, atau klik <strong>Salin Teks</strong> untuk <code>Ctrl + F</code> cepat di Editor Chapter.</p>

		<style>
			.idn-cr-stats { display:flex; flex-wrap:wrap; gap:12px; margin:14px 0 16px; }
			.idn-cr-stat-card { background:#fff; border:1px solid #dcdcde; border-radius:8px; padding:12px 16px; min-width:155px; box-shadow:0 1px 2px rgba(0,0,0,.03); }
			.idn-cr-stat-num { font-size:24px; font-weight:700; line-height:1.2; color:#1d2327; }
			.idn-cr-stat-label { font-size:12px; color:#646970; margin-top:3px; }
			.idn-cr-stat-card.is-alert { border-left:4px solid #d63638; }
			.idn-cr-stat-card.is-warn { border-left:4px solid #dba617; }
			.idn-cr-stat-card.is-ok { border-left:4px solid #00a32a; }
			.idn-cr-filters { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:10px 0 14px; }
			.idn-cr-badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:600; color:#fff; white-space:nowrap; }
			.idn-cr-loc-pill { display:inline-block; background:#f0f6fc; color:#1d4ed8; border:1px solid #bfdbfe; border-radius:4px; padding:1px 6px; font-size:11px; font-weight:600; margin-top:4px; }
			.idn-cr-diff { background:#f8fafc; border:1px solid #e2e8f0; border-radius:6px; padding:8px 10px; margin-bottom:6px; }
			.idn-cr-diff-wrong { color:#b91c1c; background:#fee2e2; padding:1px 5px; border-radius:4px; font-weight:600; }
			.idn-cr-diff-fix { color:#15803d; background:#dcfce7; padding:1px 5px; border-radius:4px; font-weight:600; }
			.idn-cr-context-box { font-size:12px; line-height:1.5; color:#334155; background:#fffbeb; border-left:3px solid #f59e0b; padding:6px 9px; border-radius:0 4px 4px 0; margin:6px 0; }
			.idn-cr-admin-hl { background:#fde047; color:#111827; padding:0 3px; border-radius:2px; font-weight:600; }
			.idn-cr-note-box { font-size:12px; color:#475569; margin-top:5px; white-space:pre-line; }
			.idn-cr-actions { display:flex; flex-wrap:wrap; gap:5px; }
			.idn-cr-count-pill { display:inline-block; background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; border-radius:999px; padding:1px 7px; font-size:11px; font-weight:700; }
		</style>

		<div class="idn-cr-stats">
			<div class="idn-cr-stat-card is-alert">
				<div class="idn-cr-stat-num"><?php echo intval( $counts['pending'] ); ?></div>
				<div class="idn-cr-stat-label">Menunggu Dicek</div>
			</div>
			<div class="idn-cr-stat-card is-warn">
				<div class="idn-cr-stat-num"><?php echo intval( $inconsist_cnt ); ?></div>
				<div class="idn-cr-stat-label">Inkonsistensi Nama / Istilah</div>
			</div>
			<div class="idn-cr-stat-card">
				<div class="idn-cr-stat-num"><?php echo intval( $counts['in_progress'] ); ?></div>
				<div class="idn-cr-stat-label">Sedang Diproses</div>
			</div>
			<div class="idn-cr-stat-card is-ok">
				<div class="idn-cr-stat-num"><?php echo intval( $counts['done'] ); ?></div>
				<div class="idn-cr-stat-label">Sudah Diperbaiki</div>
			</div>
		</div>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'pending', $base_url ) ); ?>" class="<?php echo $filter_status === 'pending' ? 'current' : ''; ?>">Menunggu (<?php echo intval( $counts['pending'] ); ?>)</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'in_progress', $base_url ) ); ?>" class="<?php echo $filter_status === 'in_progress' ? 'current' : ''; ?>">Diproses (<?php echo intval( $counts['in_progress'] ); ?>)</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'done', $base_url ) ); ?>" class="<?php echo $filter_status === 'done' ? 'current' : ''; ?>">Selesai (<?php echo intval( $counts['done'] ); ?>)</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'ignored', $base_url ) ); ?>" class="<?php echo $filter_status === 'ignored' ? 'current' : ''; ?>">Diabaikan (<?php echo intval( $counts['ignored'] ); ?>)</a> |</li>
			<li><a href="<?php echo esc_url( add_query_arg( 'status', 'all', $base_url ) ); ?>" class="<?php echo $filter_status === 'all' ? 'current' : ''; ?>">Semua (<?php echo intval( $counts['all'] ); ?>)</a></li>
		</ul>
		<div style="clear:both;"></div>

		<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" class="idn-cr-filters">
			<input type="hidden" name="post_type" value="wp-manga">
			<input type="hidden" name="page" value="idnoveland-chapter-reports">
			<input type="hidden" name="status" value="<?php echo esc_attr( $filter_status ); ?>">

			<select name="cat">
				<option value="">Semua Kategori</option>
				<?php foreach ( $categories as $ckey => $clabel ) : ?>
					<option value="<?php echo esc_attr( $ckey ); ?>" <?php selected( $filter_cat, $ckey ); ?>><?php echo esc_html( $clabel ); ?></option>
				<?php endforeach; ?>
			</select>

			<select name="manga_id">
				<option value="0">Semua Novel</option>
				<?php foreach ( $novel_options as $mid => $ntitle ) : ?>
					<option value="<?php echo intval( $mid ); ?>" <?php selected( $filter_manga, $mid ); ?>><?php echo esc_html( $ntitle ); ?></option>
				<?php endforeach; ?>
			</select>

			<input type="search" name="s_cr" value="<?php echo esc_attr( $search_kw ); ?>" placeholder="Cari istilah, nama, chapter...">
			<button type="submit" class="button">Filter</button>
			<?php if ( $filter_cat !== '' || $filter_manga > 0 || $search_kw !== '' ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'status', $filter_status, $base_url ) ); ?>" class="button">Reset</a>
			<?php endif; ?>
		</form>

		<form method="post">
			<?php wp_nonce_field( 'idn_cr_bulk_action', 'idn_cr_bulk_nonce' ); ?>
			<div class="tablenav top">
				<div class="alignleft actions bulkactions">
					<select name="idn_cr_bulk_action">
						<option value="">Aksi Massal</option>
						<option value="done">Tandai Selesai</option>
						<option value="in_progress">Tandai Diproses</option>
						<option value="ignored">Abaikan</option>
						<option value="pending">Kembalikan ke Menunggu</option>
						<option value="delete">Hapus Permanen</option>
					</select>
					<button type="submit" class="button action" onclick="if(this.form.idn_cr_bulk_action.value==='delete') return confirm('Hapus semua laporan terpilih?');">Terapkan</button>
				</div>
			</div>

			<table class="widefat striped">
				<thead>
					<tr>
						<td class="manage-column column-cb check-column"><input type="checkbox" id="idn-cr-select-all"></td>
						<th style="width:18%;">Novel &amp; Lokasi</th>
						<th style="width:14%;">Kategori &amp; Status</th>
						<th style="width:42%;">Detail Kesalahan &amp; Konteks Paragraf</th>
						<th style="width:10%;">Pelapor</th>
						<th style="width:16%;">Aksi Cepat</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $reports ) ) : ?>
						<tr><td colspan="6">Belum ada laporan kesalahan pada filter ini.</td></tr>
					<?php else : ?>
						<?php foreach ( $reports as $rep ) :
							$cat_key   = get_post_meta( $rep->ID, '_idn_cr_category', true ) ?: 'other';
							$cat_name  = isset( $categories[ $cat_key ] ) ? $categories[ $cat_key ] : 'Lainnya';
							$cat_bg    = isset( $cat_colors[ $cat_key ] ) ? $cat_colors[ $cat_key ] : '#475569';
							$wrong_t   = (string) get_post_meta( $rep->ID, '_idn_cr_wrong_text', true );
							$suggest_t = (string) get_post_meta( $rep->ID, '_idn_cr_suggest_text', true );
							$note_t    = (string) get_post_meta( $rep->ID, '_idn_cr_note', true );
							$context_t = (string) get_post_meta( $rep->ID, '_idn_cr_context', true );
							$p_idx     = (int) get_post_meta( $rep->ID, '_idn_cr_para_index', true );
							$p_tot     = (int) get_post_meta( $rep->ID, '_idn_cr_para_total', true );
							$s_pct     = (int) get_post_meta( $rep->ID, '_idn_cr_scroll_pct', true );
							$chap_url  = (string) get_post_meta( $rep->ID, '_idn_cr_chapter_url', true );
							$chap_name = (string) get_post_meta( $rep->ID, '_idn_cr_chapter_name', true );
							$novel_nm  = (string) get_post_meta( $rep->ID, '_idn_cr_novel_title', true );
							$manga_id  = (int) get_post_meta( $rep->ID, '_idn_cr_manga_id', true );
							$sender_t  = (string) ( get_post_meta( $rep->ID, '_idn_cr_sender', true ) ?: 'Pembaca' );
							$count_t   = max( 1, (int) get_post_meta( $rep->ID, '_idn_cr_count', true ) );
							$status_t  = (string) ( get_post_meta( $rep->ID, '_idn_cr_status', true ) ?: 'pending' );
							$edit_url  = $manga_id ? get_edit_post_link( $manga_id ) : '';

							$jump_url = $chap_url;
							if ( $jump_url && $p_idx > 0 ) {
								$jump_args = array( 'idn_goto_p' => $p_idx );
								if ( $wrong_t !== '' ) {
									$jump_args['idn_hl'] = rawurlencode( mb_substr( $wrong_t, 0, 120 ) );
								}
								$jump_url = add_query_arg( $jump_args, $jump_url );
							}

							$cur_args = array(
								'status'   => $filter_status,
								'cat'      => $filter_cat,
								'manga_id' => $filter_manga,
								's_cr'     => $search_kw,
							);
							$copy_source = $wrong_t !== '' ? $wrong_t : mb_substr( $context_t, 0, 90 );
							?>
							<tr>
								<th scope="row" class="check-column">
									<input type="checkbox" name="report_ids[]" value="<?php echo intval( $rep->ID ); ?>">
								</th>
								<td>
									<?php if ( $novel_nm !== '' ) : ?>
										<strong><?php echo esc_html( $novel_nm ); ?></strong><br>
									<?php endif; ?>
									<span><?php echo esc_html( $chap_name ?: 'Chapter' ); ?></span><br>
									<?php if ( $p_idx > 0 ) : ?>
										<span class="idn-cr-loc-pill">
											Paragraf #<?php echo intval( $p_idx ); ?><?php echo $p_tot > 0 ? ' / ' . intval( $p_tot ) : ''; ?><?php echo $s_pct > 0 ? ' (~' . intval( $s_pct ) . '%)' : ''; ?>
										</span>
									<?php else : ?>
										<span class="idn-cr-loc-pill" style="background:#f1f5f9;color:#475569;border-color:#cbd5e1;">Keseluruhan Chapter</span>
									<?php endif; ?>
								</td>
								<td>
									<span class="idn-cr-badge" style="background:<?php echo esc_attr( $cat_bg ); ?>;"><?php echo esc_html( $cat_name ); ?></span><br>
									<small style="display:inline-block;margin-top:5px;color:#475569;">Status: <strong><?php echo esc_html( $status_labels[ $status_t ] ?? $status_t ); ?></strong></small>
									<?php if ( $count_t > 1 ) : ?>
										<br><span class="idn-cr-count-pill" style="margin-top:4px;"><?php echo intval( $count_t ); ?>x dilaporkan</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $wrong_t !== '' || $suggest_t !== '' ) : ?>
										<div class="idn-cr-diff">
											<?php if ( $wrong_t !== '' ) : ?>
												<div><small>Teks di chapter:</small> <span class="idn-cr-diff-wrong"><?php echo esc_html( $wrong_t ); ?></span></div>
											<?php endif; ?>
											<?php if ( $suggest_t !== '' ) : ?>
												<div style="margin-top:4px;"><small>Seharusnya:</small> <span class="idn-cr-diff-fix"><?php echo esc_html( $suggest_t ); ?></span></div>
											<?php endif; ?>
										</div>
									<?php endif; ?>

									<?php if ( $context_t !== '' ) : ?>
										<div class="idn-cr-context-box">
											<?php echo wp_kses( idnoveland_highlight_report_context( $context_t, $wrong_t ), array( 'mark' => array( 'class' => array() ) ) ); ?>
										</div>
									<?php endif; ?>

									<?php if ( $note_t !== '' ) : ?>
										<div class="idn-cr-note-box"><strong>Catatan pembaca:</strong> <?php echo esc_html( $note_t ); ?></div>
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( $sender_t ); ?><br>
									<small style="color:#646970;"><?php echo esc_html( get_the_date( 'd M Y H:i', $rep ) ); ?></small>
								</td>
								<td>
									<div class="idn-cr-actions">
										<?php if ( $jump_url ) : ?>
											<a class="button button-small button-primary" href="<?php echo esc_url( $jump_url ); ?>" target="_blank" rel="noopener">
												📍 <?php echo $p_idx > 0 ? 'Buka & Sorot P#' . intval( $p_idx ) : 'Buka Chapter'; ?>
											</a>
										<?php endif; ?>

										<?php if ( $copy_source !== '' ) : ?>
											<button type="button" class="button button-small idn-cr-copy-btn" data-copy="<?php echo esc_attr( $copy_source ); ?>">📋 Salin Teks</button>
										<?php endif; ?>

										<?php if ( $edit_url ) : ?>
											<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>" target="_blank" rel="noopener">✏️ Edit Novel</a>
										<?php endif; ?>

										<?php if ( $status_t !== 'done' ) : ?>
											<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( $cur_args, array( 'idn_cr_action' => 'done', 'report_id' => $rep->ID ) ), $base_url ), 'idn_cr_act_' . $rep->ID ) ); ?>">✓ Selesai</a>
										<?php endif; ?>

										<?php if ( $status_t === 'pending' ) : ?>
											<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( $cur_args, array( 'idn_cr_action' => 'in_progress', 'report_id' => $rep->ID ) ), $base_url ), 'idn_cr_act_' . $rep->ID ) ); ?>">Proses</a>
										<?php endif; ?>

										<?php if ( $status_t !== 'ignored' ) : ?>
											<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( $cur_args, array( 'idn_cr_action' => 'ignored', 'report_id' => $rep->ID ) ), $base_url ), 'idn_cr_act_' . $rep->ID ) ); ?>">Abaikan</a>
										<?php endif; ?>

										<a class="button button-small" style="color:#b91c1c;" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array_merge( $cur_args, array( 'idn_cr_action' => 'delete', 'report_id' => $rep->ID ) ), $base_url ), 'idn_cr_act_' . $rep->ID ) ); ?>" onclick="return confirm('Hapus laporan ini secara permanen?');">Hapus</a>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</form>

		<script>
		document.addEventListener('DOMContentLoaded', function() {
			const selectAll = document.getElementById('idn-cr-select-all');
			if (selectAll) {
				selectAll.addEventListener('change', function() {
					document.querySelectorAll('input[name="report_ids[]"]').forEach(cb => {
						cb.checked = selectAll.checked;
					});
				});
			}

			document.querySelectorAll('.idn-cr-copy-btn').forEach(btn => {
				btn.addEventListener('click', function() {
					const text = this.getAttribute('data-copy') || '';
					if (!text) return;
					const origLabel = this.textContent;
					const done = () => {
						this.textContent = '✓ Tersalin!';
						setTimeout(() => { this.textContent = origLabel; }, 1400);
					};
					if (navigator.clipboard && navigator.clipboard.writeText) {
						navigator.clipboard.writeText(text).then(done).catch(done);
					} else {
						const ta = document.createElement('textarea');
						ta.value = text;
						document.body.appendChild(ta);
						ta.select();
						try { document.execCommand('copy'); } catch (e) {}
						ta.remove();
						done();
					}
				});
			});
		});
		</script>
	</div>
	<?php
}

// 7. Antarmuka Pembaca di Halaman Baca Chapter
add_action( 'wp_footer', 'idnoveland_chapter_report_reader_script', 105 );
function idnoveland_chapter_report_reader_script() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	$ajax_url    = admin_url( 'admin-ajax.php' );
	$manga_id    = get_the_ID();
	$novel_title = get_the_title( $manga_id );
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const readingContainer = document.querySelector('.reading-content');
		if (!readingContainer) return;

		const textTarget = readingContainer.querySelector('.text-left') || readingContainer;
		const paragraphs = Array.from(textTarget.querySelectorAll('p')).filter(p => (p.textContent || '').trim().length > 0);
		if (!paragraphs.length) return;

		// Beri nomor paragraf konsisten (1-based)
		paragraphs.forEach((p, idx) => {
			p.setAttribute('data-idn-p-num', String(idx + 1));
		});

		const ajaxUrl = '<?php echo esc_url_raw( $ajax_url ); ?>';
		const mangaId = '<?php echo absint( $manga_id ); ?>';
		const novelTitlePhp = <?php echo wp_json_encode( (string) $novel_title ); ?>;

		let selectedParaNum = 0;
		let isPickingPara = false;
		let activeCategory = 'character_name';

		// Ambil teks paragraf yang bersih (membuang lencana catatan pribadi)
		function getCleanParagraphText(pEl) {
			if (!pEl) return '';
			const clone = pEl.cloneNode(true);
			clone.querySelectorAll('.idn-scene-note-badge, .idn-scene-pin').forEach(el => el.remove());
			return (clone.textContent || '').trim().replace(/\s+/g, ' ');
		}

		function escapeHtml(str) {
			return String(str)
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;');
		}

		function escapeRegExp(str) {
			return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
		}

		// Toast notifikasi khusus laporan
		const toastEl = document.createElement('div');
		toastEl.className = 'idn-cr-toast';
		document.body.appendChild(toastEl);
		let toastTimer = null;
		function showReportToast(msg, isError) {
			toastEl.textContent = msg;
			toastEl.classList.toggle('is-error', Boolean(isError));
			toastEl.classList.add('is-visible');
			clearTimeout(toastTimer);
			toastTimer = setTimeout(() => toastEl.classList.remove('is-visible'), 2800);
		}

		// A. INTEGRASI 1: Sisipkan tombol "Lapor Salah" di bilah ketuk paragraf (.idn-p-note-trigger)
		const noteTriggerBar = document.querySelector('.idn-p-note-trigger');
		if (noteTriggerBar && !document.getElementById('idn-open-p-report')) {
			const reportTrigBtn = document.createElement('button');
			reportTrigBtn.type = 'button';
			reportTrigBtn.className = 'idn-p-note-trigger__btn idn-p-note-trigger__report';
			reportTrigBtn.id = 'idn-open-p-report';
			reportTrigBtn.innerHTML = '<span>🚩</span><span>Lapor Salah</span>';

			const closeTrig = noteTriggerBar.querySelector('#idn-close-p-trigger');
			if (closeTrig) {
				noteTriggerBar.insertBefore(reportTrigBtn, closeTrig);
			} else {
				noteTriggerBar.appendChild(reportTrigBtn);
			}

			reportTrigBtn.addEventListener('click', function(e) {
				e.stopPropagation();
				const selectedP = textTarget.querySelector('p.is-p-selected');
				const pNum = selectedP ? parseInt(selectedP.getAttribute('data-idn-p-num') || '0', 10) : 0;
				if (closeTrig) closeTrig.click();
				openReportModal({ paraNum: pNum, wrongText: '' });
			});
		}

		// B. INTEGRASI 2: Tombol mengambang saat pembaca memblok/menyorot teks
		const selBtn = document.createElement('button');
		selBtn.type = 'button';
		selBtn.className = 'idn-cr-sel-btn';
		selBtn.id = 'idn-cr-sel-btn';
		selBtn.innerHTML = '<span>🚩</span><span>Lapor Bagian Ini</span>';
		document.body.appendChild(selBtn);

		let pendingSelData = null;
		let selTimer = null;

		function hideSelBtn() {
			selBtn.classList.remove('is-visible');
			pendingSelData = null;
		}

		function checkTextSelection() {
			if (isPickingPara || modalOverlay.classList.contains('is-open')) {
				hideSelBtn();
				return;
			}
			const sel = window.getSelection ? window.getSelection() : null;
			if (!sel || sel.isCollapsed || sel.rangeCount === 0) {
				hideSelBtn();
				return;
			}
			const text = sel.toString().trim().replace(/\s+/g, ' ');
			if (text.length < 2 || text.length > 220) {
				hideSelBtn();
				return;
			}
			const range = sel.getRangeAt(0);
			const commonEl = range.commonAncestorContainer.nodeType === 1
				? range.commonAncestorContainer
				: range.commonAncestorContainer.parentElement;

			if (!commonEl || !textTarget.contains(commonEl) || commonEl.closest('.idn-scene-note-badge, input, textarea, button')) {
				hideSelBtn();
				return;
			}

			const pEl = commonEl.closest('p[data-idn-p-num]');
			const pNum = pEl ? parseInt(pEl.getAttribute('data-idn-p-num') || '0', 10) : 0;
			const rect = range.getBoundingClientRect();
			if (!rect || (rect.width === 0 && rect.height === 0)) {
				hideSelBtn();
				return;
			}

			pendingSelData = { paraNum: pNum, wrongText: text };

			const btnW = 165;
			const left = Math.min(Math.max(rect.left + (rect.width / 2) - (btnW / 2), 10), window.innerWidth - btnW - 10);
			const top = rect.top > 60 ? (rect.top - 46) : (rect.bottom + 10);

			selBtn.style.left = left + 'px';
			selBtn.style.top = top + 'px';
			selBtn.classList.add('is-visible');
		}

		document.addEventListener('selectionchange', function() {
			clearTimeout(selTimer);
			selTimer = setTimeout(checkTextSelection, 180);
		});

		selBtn.addEventListener('pointerdown', function(e) {
			e.preventDefault();
			e.stopPropagation();
			if (pendingSelData) {
				const data = Object.assign({}, pendingSelData);
				hideSelBtn();
				if (window.getSelection) {
					try { window.getSelection().removeAllRanges(); } catch (err) {}
				}
				openReportModal(data);
			}
		});

		window.addEventListener('scroll', hideSelBtn, { passive: true });

		// C. INTEGRASI 3: Kotak lapor ringkas di bagian akhir teks chapter
		const footerBox = document.createElement('div');
		footerBox.className = 'idn-cr-footer-card';
		footerBox.innerHTML = `
			<div class="idn-cr-footer-card__text">
				<strong>Menemukan nama karakter berubah atau salah terjemah?</strong>
				<span>Ketuk paragraf, blok kata yang salah, atau laporkan langsung ke penerjemah.</span>
			</div>
			<button type="button" class="idn-cr-footer-card__btn" id="idn-cr-footer-open">
				<span>🚩</span><span>Lapor Kesalahan</span>
			</button>
		`;
		readingContainer.appendChild(footerBox);

		document.getElementById('idn-cr-footer-open').addEventListener('click', function() {
			openReportModal({ paraNum: 0, wrongText: '' });
		});

		// D. Banner Mode Bidik Paragraf (saat user ingin menunjuk paragraf dari teks)
		const pickBanner = document.createElement('div');
		pickBanner.className = 'idn-cr-pick-banner';
		pickBanner.innerHTML = `
			<span>🎯 Ketuk paragraf yang bermasalah di teks cerita</span>
			<button type="button" id="idn-cr-pick-cancel">Batal</button>
		`;
		document.body.appendChild(pickBanner);

		function stopPickingMode(reopenModal) {
			isPickingPara = false;
			document.body.classList.remove('idn-cr-picking-mode');
			pickBanner.classList.remove('is-visible');
			if (reopenModal) {
				modalOverlay.classList.add('is-open');
				modalOverlay.setAttribute('aria-hidden', 'false');
			}
		}

		document.getElementById('idn-cr-pick-cancel').addEventListener('click', function() {
			stopPickingMode(true);
		});

		// Tangkap klik paragraf pada fase capture saat Mode Bidik aktif
		textTarget.addEventListener('click', function(e) {
			if (!isPickingPara) return;
			const pEl = e.target.closest('p[data-idn-p-num]');
			if (!pEl) return;
			e.preventDefault();
			e.stopImmediatePropagation();
			const num = parseInt(pEl.getAttribute('data-idn-p-num') || '0', 10);
			setSelectedParagraph(num);
			stopPickingMode(true);
		}, true);

		// E. Modal Formulir Laporan Kaya & Detail
		const modalOverlay = document.createElement('div');
		modalOverlay.className = 'idn-cr-overlay';
		modalOverlay.id = 'idn-cr-overlay';
		modalOverlay.setAttribute('aria-hidden', 'true');
		modalOverlay.innerHTML = `
			<div class="idn-cr-modal" role="dialog" aria-modal="true" aria-labelledby="idn-cr-modal-title">
				<div class="idn-cr-modal__head">
					<div>
						<h3 id="idn-cr-modal-title">🚩 Lapor Kesalahan Chapter</h3>
						<small id="idn-cr-modal-sub">Bantu penerjemah menjaga konsistensi nama &amp; terjemahan</small>
					</div>
					<button type="button" class="idn-cr-close" id="idn-cr-close" aria-label="Tutup">✕</button>
				</div>

				<form id="idn-cr-form" class="idn-cr-form">
					<input type="text" name="website_hp" id="idn-cr-hp" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;">

					<div class="idn-cr-loc-box">
						<div class="idn-cr-loc-head">
							<span class="idn-cr-loc-tag" id="idn-cr-loc-tag">📍 Keseluruhan Chapter</span>
							<div class="idn-cr-loc-btns">
								<button type="button" class="idn-cr-mini-btn" id="idn-cr-pick-btn">🎯 Pilih Paragraf</button>
								<button type="button" class="idn-cr-mini-btn" id="idn-cr-clear-p" style="display:none;">Reset</button>
							</div>
						</div>
						<div class="idn-cr-preview" id="idn-cr-preview">Belum ada paragraf dipilih. Anda bisa mengetuk "Pilih Paragraf" untuk menunjuk lokasi spesifik, atau langsung laporkan untuk keseluruhan chapter.</div>
					</div>

					<div class="idn-cr-field">
						<label>Jenis Masalah</label>
						<div class="idn-cr-chips" id="idn-cr-chips">
							<button type="button" class="idn-cr-chip is-active" data-cat="character_name">Nama Karakter Berubah</button>
							<button type="button" class="idn-cr-chip" data-cat="term_mismatch">Istilah / Skill Inkonsisten</button>
							<button type="button" class="idn-cr-chip" data-cat="mistranslation">Salah Terjemah</button>
							<button type="button" class="idn-cr-chip" data-cat="typo">Typo / Ejaan</button>
							<button type="button" class="idn-cr-chip" data-cat="missing_raw">Terpotong / Duplikat / Raw</button>
							<button type="button" class="idn-cr-chip" data-cat="other">Lainnya</button>
						</div>
					</div>

					<div class="idn-cr-grid">
						<div class="idn-cr-field">
							<label for="idn-cr-wrong">Teks di Chapter (Salah / Berubah)</label>
							<input type="text" id="idn-cr-wrong" maxlength="260" placeholder="Mis. Artur / Pedang Suci" autocomplete="off">
						</div>
						<div class="idn-cr-field">
							<label for="idn-cr-suggest">Seharusnya / Usulan Perbaikan</label>
							<input type="text" id="idn-cr-suggest" maxlength="260" placeholder="Mis. Arthur / Holy Sword" autocomplete="off">
						</div>
					</div>

					<div class="idn-cr-field">
						<label for="idn-cr-note">Keterangan / Referensi Chapter Sebelumnya <span class="idn-cr-opt">(opsional)</span></label>
						<textarea id="idn-cr-note" rows="3" maxlength="800" placeholder="Contoh: Di chapter sebelumnya namanya ditulis Arthur, di paragraf ini berubah jadi Artur..."></textarea>
					</div>

					<div class="idn-cr-actions">
						<button type="button" class="idn-cr-btn-cancel" id="idn-cr-cancel">Batal</button>
						<button type="submit" class="idn-cr-btn-submit" id="idn-cr-submit">Kirim Laporan</button>
					</div>
				</form>
			</div>
		`;
		document.body.appendChild(modalOverlay);

		const locTagEl    = document.getElementById('idn-cr-loc-tag');
		const previewEl   = document.getElementById('idn-cr-preview');
		const clearPBtn   = document.getElementById('idn-cr-clear-p');
		const wrongInput  = document.getElementById('idn-cr-wrong');
		const suggestInp  = document.getElementById('idn-cr-suggest');
		const noteInput   = document.getElementById('idn-cr-note');
		const submitBtn   = document.getElementById('idn-cr-submit');
		const hpInput     = document.getElementById('idn-cr-hp');

		function updateContextPreview() {
			if (selectedParaNum > 0 && paragraphs[selectedParaNum - 1]) {
				const pEl = paragraphs[selectedParaNum - 1];
				const clean = getCleanParagraphText(pEl);
				const pct = Math.round((selectedParaNum / paragraphs.length) * 100);
				locTagEl.textContent = '📍 Paragraf #' + selectedParaNum + ' dari ' + paragraphs.length + ' (~' + pct + '%)';
				clearPBtn.style.display = 'inline-flex';

				const trimmed = clean.length > 260 ? clean.slice(0, 260) + '…' : clean;
				const wrongVal = wrongInput.value.trim();
				if (wrongVal.length >= 2) {
					const safeTxt = escapeHtml(trimmed);
					const safeNeedle = escapeHtml(wrongVal);
					const rx = new RegExp(escapeRegExp(safeNeedle), 'gi');
					previewEl.innerHTML = safeTxt.replace(rx, '<mark class="idn-cr-preview-hl">$&</mark>');
				} else {
					previewEl.textContent = trimmed;
				}
			} else {
				locTagEl.textContent = '📍 Keseluruhan Chapter';
				clearPBtn.style.display = 'none';
				previewEl.textContent = 'Belum ada paragraf dipilih. Tekan "Pilih Paragraf" untuk menunjuk lokasi spesifik, atau langsung tulis laporan chapter.';
			}
		}

		function setSelectedParagraph(pNum) {
			selectedParaNum = (pNum > 0 && pNum <= paragraphs.length) ? pNum : 0;
			updateContextPreview();
		}

		function openReportModal(opts) {
			const o = opts || {};
			setSelectedParagraph(o.paraNum || 0);
			wrongInput.value = o.wrongText || '';
			suggestInp.value = '';
			noteInput.value = '';
			updateContextPreview();

			modalOverlay.classList.add('is-open');
			modalOverlay.setAttribute('aria-hidden', 'false');
			document.body.style.overflow = 'hidden';

			setTimeout(() => {
				if (wrongInput.value.trim() !== '') {
					suggestInp.focus();
				} else {
					wrongInput.focus();
				}
			}, 70);
		}

		function closeReportModal() {
			modalOverlay.classList.remove('is-open');
			modalOverlay.setAttribute('aria-hidden', 'true');
			document.body.style.overflow = '';
		}

		// Chip kategori
		document.querySelectorAll('#idn-cr-chips .idn-cr-chip').forEach(chip => {
			chip.addEventListener('click', function() {
				activeCategory = this.getAttribute('data-cat') || 'other';
				document.querySelectorAll('#idn-cr-chips .idn-cr-chip').forEach(c => c.classList.remove('is-active'));
				this.classList.add('is-active');
			});
		});

		wrongInput.addEventListener('input', updateContextPreview);

		document.getElementById('idn-cr-pick-btn').addEventListener('click', function() {
			modalOverlay.classList.remove('is-open');
			modalOverlay.setAttribute('aria-hidden', 'true');
			document.body.style.overflow = '';
			isPickingPara = true;
			document.body.classList.add('idn-cr-picking-mode');
			pickBanner.classList.add('is-visible');
		});

		clearPBtn.addEventListener('click', function() {
			setSelectedParagraph(0);
		});

		document.getElementById('idn-cr-close').addEventListener('click', closeReportModal);
		document.getElementById('idn-cr-cancel').addEventListener('click', closeReportModal);
		modalOverlay.addEventListener('click', function(e) {
			if (e.target === modalOverlay) closeReportModal();
		});
		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape') {
				if (isPickingPara) stopPickingMode(true);
				else if (modalOverlay.classList.contains('is-open')) closeReportModal();
			}
		});

		// Pengiriman laporan via AJAX
		document.getElementById('idn-cr-form').addEventListener('submit', function(e) {
			e.preventDefault();
			const wrongVal = wrongInput.value.trim();
			const suggestVal = suggestInp.value.trim();
			const noteVal = noteInput.value.trim();

			if (!wrongVal && !suggestVal && !noteVal) {
				showReportToast('Isi minimal teks yang salah atau keterangan masalahnya.', true);
				wrongInput.focus();
				return;
			}

			const pEl = selectedParaNum > 0 ? paragraphs[selectedParaNum - 1] : null;
			const contextText = pEl ? getCleanParagraphText(pEl).slice(0, 680) : '';
			const scrollPct = selectedParaNum > 0
				? Math.round((selectedParaNum / paragraphs.length) * 100)
				: Math.round(((window.scrollY + 100) / Math.max(1, document.documentElement.scrollHeight)) * 100);

			const chapHeading = (
				document.querySelector('h1#chapter-heading, .chapter-heading, h1.entry-title, h1')?.textContent ||
				document.title ||
				''
			).trim();

			const payload = new URLSearchParams();
			payload.append('action', 'idnoveland_submit_chapter_report');
			payload.append('category', activeCategory);
			payload.append('wrong_text', wrongVal);
			payload.append('suggest_text', suggestVal);
			payload.append('note', noteVal);
			payload.append('context', contextText);
			payload.append('para_index', String(selectedParaNum));
			payload.append('para_total', String(paragraphs.length));
			payload.append('scroll_pct', String(Math.min(100, Math.max(0, scrollPct))));
			payload.append('chapter_url', window.location.href);
			payload.append('chapter_name', chapHeading.slice(0, 180));
			payload.append('novel_title', (novelTitlePhp || '').slice(0, 180));
			payload.append('manga_id', mangaId);
			payload.append('website_hp', hpInput.value);

			submitBtn.disabled = true;
			submitBtn.textContent = 'Mengirim...';

			fetch(ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: payload.toString()
			})
			.then(res => res.json())
			.then(data => {
				if (data && data.success) {
					closeReportModal();
					showReportToast(data.data?.message || 'Laporan berhasil dikirim!', false);
				} else {
					showReportToast(data?.data?.message || 'Gagal mengirim laporan.', true);
				}
			})
			.catch(() => {
				showReportToast('Koneksi bermasalah. Silakan coba lagi.', true);
			})
			.finally(() => {
				submitBtn.disabled = false;
				submitBtn.textContent = 'Kirim Laporan';
			});
		});

		// F. AUTO-SCROLL & SOROT LOKASI LAPORAN SAAT ADMIN MEMBUKA LINK (?idn_goto_p=X&idn_hl=...)
		const params = new URLSearchParams(window.location.search);
		const gotoP = parseInt(params.get('idn_goto_p') || '0', 10);
		const hlRaw = params.get('idn_hl') || '';
		let hlTerm = '';
		try { hlTerm = decodeURIComponent(hlRaw).trim(); } catch (e) { hlTerm = hlRaw.trim(); }

		if (gotoP > 0 && paragraphs[gotoP - 1]) {
			const targetP = paragraphs[gotoP - 1];
			targetP.classList.add('idn-cr-admin-focus');

			// Sorot kata spesifik di dalam paragraf target secara aman
			if (hlTerm.length >= 2) {
				const rx = new RegExp(escapeRegExp(hlTerm), 'gi');
				const walker = document.createTreeWalker(targetP, NodeFilter.SHOW_TEXT, null);
				const nodes = [];
				let cur;
				while ((cur = walker.nextNode())) {
					if (cur.nodeValue && rx.test(cur.nodeValue)) {
						nodes.push(cur);
					}
					rx.lastIndex = 0;
				}
				nodes.forEach(node => {
					const txt = node.nodeValue;
					rx.lastIndex = 0;
					const frag = document.createDocumentFragment();
					let last = 0, m;
					while ((m = rx.exec(txt)) !== null) {
						if (m.index > last) frag.appendChild(document.createTextNode(txt.slice(last, m.index)));
						const mk = document.createElement('mark');
						mk.className = 'idn-cr-focus-mark';
						mk.textContent = m[0];
						frag.appendChild(mk);
						last = rx.lastIndex;
					}
					if (last < txt.length) frag.appendChild(document.createTextNode(txt.slice(last)));
					node.parentNode.replaceChild(frag, node);
				});
			}

			// Banner petunjuk lokasi untuk admin/editor
			const jumpBanner = document.createElement('div');
			jumpBanner.className = 'idn-cr-jump-banner';
			jumpBanner.innerHTML =
				'<span>📍 Lokasi Laporan: <strong>Paragraf #' + gotoP + '</strong>' +
				(hlTerm ? ' — "<em>' + escapeHtml(hlTerm.slice(0, 60)) + '</em>"' : '') +
				'</span>' +
				'<button type="button" id="idn-cr-jump-close">✕</button>';
			document.body.appendChild(jumpBanner);

			document.getElementById('idn-cr-jump-close').addEventListener('click', function() {
				jumpBanner.remove();
				targetP.classList.remove('idn-cr-admin-focus');
			});

			setTimeout(() => {
				targetP.scrollIntoView({ behavior: 'smooth', block: 'center' });
			}, 260);
		}
	});
	</script>
	<?php
}
/* ==========================================================================
   IDNOVELAND: LOKALISASI BAHASA INDONESIA (RINGAN, CEPAT & AMAN AJAX BOOKMARK)
   ========================================================================== */
add_filter( 'gettext', 'idnoveland_fast_indonesian_ui_strings', 20, 3 );
function idnoveland_fast_indonesian_ui_strings( $translated, $text, $domain ) {
	if ( is_admin() ) {
		return $translated;
	}

	// Batasi hanya pada domain tema Madara & WordPress inti agar eksekusi PHP cepat (tidak lag)
	if ( $domain !== 'madara' && $domain !== 'wp-manga' && $domain !== 'default' && $domain !== '' ) {
		return $translated;
	}

	// Saat AJAX bookmark berjalan, JANGAN ubah string status bookmark di gettext agar JSON/HTML parser madara.js tetap valid
	$is_bookmark_ajax = wp_doing_ajax() && isset( $_REQUEST['action'] ) && $_REQUEST['action'] === 'wp-manga-user-action';

	static $exact_map = array(
		'Continue reading'      => 'Lanjutkan Membaca',
		'Continue Reading'      => 'Lanjutkan Membaca',
		'Read First'            => 'Baca Bab 1',
		'Read Last'             => 'Baca Terbaru',
		'SUMMARY'               => 'SINOPSIS',
		'Summary'               => 'Sinopsis',
		'Show more'             => 'Selengkapnya',
		'Show less'             => 'Ringkas',
		'0 comments'            => '0 komentar',
		'1 comment'             => '1 komentar',
		'1 comments'            => '1 komentar',
		'No comments'           => 'Belum ada komentar',
		'Leave a Reply'         => 'Tulis Komentar',
		'Your Rating'           => 'Rating Anda',
		'Average'               => 'Rata-rata',
		'Alternative'           => 'Judul Alternatif',
		'Author(s)'             => 'Penulis',
		'Author'                => 'Penulis',
		'Artist(s)'             => 'Ilustrator',
		'Artist'                => 'Ilustrator',
		'Genre(s)'              => 'Genre',
		'Tag(s)'                => 'Tag',
		'Type'                  => 'Tipe',
		'Release'               => 'Tahun Rilis',
		'Status'                => 'Status',
		'Rank'                  => 'Peringkat',
		'OnGoing'               => 'Berlangsung',
		'Completed'             => 'Tamat',
		'Canceled'              => 'Dibatalkan',
		'On Hold'               => 'Ditunda',
		'Latest Novel Releases' => 'Rilis Novel Terbaru',
		'NOVEL DISCUSSION'      => 'DISKUSI NOVEL',
		'Edit This Novel'       => 'Edit Novel Ini',
		'Search...'             => 'Cari novel...',
		'Load more'             => 'Muat Lebih Banyak',
	);

	if ( isset( $exact_map[ $text ] ) ) {
		return $exact_map[ $text ];
	}
	if ( isset( $exact_map[ $translated ] ) ) {
		return $exact_map[ $translated ];
	}

	if ( ! $is_bookmark_ajax ) {
		if ( $text === 'Bookmark This' || $translated === 'Bookmark This' ) {
			return 'Simpan ke Rak';
		}
		if ( $text === 'Bookmarked' || $translated === 'Bookmarked' || $text === 'You bookmarked this' || $translated === 'You bookmarked this' ) {
			return 'Tersimpan di Rak';
		}
	}

	if ( strpos( $translated, 'comment' ) !== false && preg_match( '/^(\d+)\s+comments?$/i', trim( $translated ), $m ) ) {
		return $m[1] . ' komentar';
	}

	return $translated;
}

add_action( 'wp_footer', 'idnoveland_fast_indonesian_dom_sync', 110 );
function idnoveland_fast_indonesian_dom_sync() {
	if ( is_admin() ) {
		return;
	}
	?>
	<script>
	(function() {
		var MAP = {
			'continue reading': 'Lanjutkan Membaca',
			'read first': 'Baca Bab 1',
			'read last': 'Baca Terbaru',
			'bookmark this': 'Simpan ke Rak',
			'bookmarked': 'Tersimpan di Rak',
			'you bookmarked this': 'Tersimpan di Rak',
			'summary': 'SINOPSIS',
			'show more': 'Selengkapnya',
			'show less': 'Ringkas',
			'your rating': 'Rating Anda',
			'alternative': 'Judul Alternatif',
			'author(s)': 'Penulis',
			'artist(s)': 'Ilustrator',
			'genre(s)': 'Genre',
			'tag(s)': 'Tag',
			'type': 'Tipe',
			'release': 'Tahun Rilis',
			'ongoing': 'Berlangsung',
			'completed': 'Tamat',
			'on hold': 'Ditunda',
			'canceled': 'Dibatalkan',
			'novel discussion': 'DISKUSI NOVEL',
			'manga discussion': 'DISKUSI NOVEL'
		};

		function syncIndonesianUI(root) {
			var scope = root || document;
			var selectors = [
				'#init-links a',
				'#init-links button',
				'.manga-action .action_detail span',
				'.c-blog__heading h2',
				'.c-blog__heading h4',
				'.c-blog__heading .h4',
				'.summary-heading h5',
				'.summary-content',
				'.post-status .summary-content',
				'.c-content-readmore span',
				'.c-content-readmore a',
				'.idn-rating-summary span',
				'.post-total-rating span'
			].join(',');

			scope.querySelectorAll(selectors).forEach(function(el) {
				el.childNodes.forEach(function(node) {
					if (node.nodeType !== Node.TEXT_NODE) return;
					var raw = node.nodeValue;
					var trimmed = raw.trim();
					if (!trimmed) return;

					var lower = trimmed.toLowerCase();
					if (MAP[lower]) {
						node.nodeValue = raw.replace(trimmed, MAP[lower]);
						return;
					}
					var cm = trimmed.match(/^(\d+)\s+comments?$/i);
					if (cm) {
						node.nodeValue = raw.replace(trimmed, cm[1] + ' komentar');
					}
				});
			});
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', function() {
				syncIndonesianUI(document);
			});
		} else {
			syncIndonesianUI(document);
		}

		// Sinkronkan ulang secara bersih tepat setelah jQuery AJAX Madara (Bookmark / Rating) selesai
		if (window.jQuery) {
			window.jQuery(document).ajaxComplete(function(event, xhr, settings) {
				if (settings && settings.data && String(settings.data).indexOf('wp-manga') !== -1) {
					setTimeout(function() {
						syncIndonesianUI(document);
					}, 20);
				}
			});
		}

		// Pantau khusus tombol Show more / Show less pada sinopsis
		var summaryWrap = document.querySelector('.summary__content, .description-summary');
		if (summaryWrap && typeof MutationObserver !== 'undefined') {
			new MutationObserver(function() {
				syncIndonesianUI(summaryWrap);
			}).observe(summaryWrap, { childList: true, subtree: true });
		}
	})();
	</script>
	<?php
}

