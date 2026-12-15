<?php
/**
 * Idnoveland: Anti-FOUC Instan (Chapter Spontan + Info Novel Tampil Serempak Tanpa Judul Sendirian)
 * File: madara-child/inc/anti-fouc.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. SUNTIKKAN CLASS BODY DARI SERVER (SEBELUM BROWSER MENGGAMBAR FRAME 1)
   ========================================================================== */
add_filter( 'body_class', 'idnoveland_server_side_body_classes', 20 );
function idnoveland_server_side_body_classes( $classes ) {
	if ( is_admin() ) {
		return $classes;
	}

	if ( ! in_array( 'idn-has-app-header', $classes, true ) ) {
		$classes[] = 'idn-has-app-header';
	}

	$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	if ( strpos( $req_uri, 'user-settings' ) !== false && ! in_array( 'idn-bookshelf-page', $classes, true ) ) {
		$classes[] = 'idn-bookshelf-page';
	}

	if ( is_singular( 'wp-manga' ) ) {
		$chap_slug = sanitize_title( (string) get_query_var( 'chapter' ) );
		if ( $chap_slug === '' ) {
			$post_id    = get_queried_object_id();
			$manga_path = trim( (string) wp_parse_url( get_permalink( $post_id ), PHP_URL_PATH ), '/' );
			$req_path   = trim( (string) wp_parse_url( $req_uri, PHP_URL_PATH ), '/' );
			if ( $manga_path !== '' && strpos( $req_path, $manga_path . '/' ) === 0 ) {
				$rest = trim( substr( $req_path, strlen( $manga_path ) + 1 ), '/' );
				if ( $rest !== '' && strpos( $rest, 'page/' ) !== 0 ) {
					$chap_slug = $rest;
				}
			}
		}

		if ( $chap_slug === '' ) {
			if ( ! in_array( 'idn-novel-info-page', $classes, true ) ) {
				$classes[] = 'idn-novel-info-page';
			}
		} else {
			if ( ! in_array( 'idn-chapter-page', $classes, true ) ) {
				$classes[] = 'idn-chapter-page';
			}
		}
	}

	return $classes;
}

/* ==========================================================================
   2. CRITICAL CSS & KUNCI TEMA / KERTAS BACA DI PUNCAK <head> (PRIORITY 0)
   ========================================================================== */
add_action( 'wp_head', 'idnoveland_critical_anti_fouc_head', 0 );
function idnoveland_critical_anti_fouc_head() {
	if ( is_admin() ) {
		return;
	}
	?>
	<style id="idn-critical-anti-fouc">
		/* A. Sembunyikan total header & toolbar lama Madara sejak milidetik ke-0 */
		header.site-header,
		.c-header__top,
		.c-sub-header-nav,
		.mobile-navigation,
		#text-chapter-toolbar {
			display: none !important;
			visibility: hidden !important;
			height: 0 !important;
			overflow: hidden !important;
		}

		/* B. Sediakan ruang 56px di puncak body sebelum #idn-app-header naik */
		body.idn-has-app-header:not(.idn-header-ready) {
			padding-top: 56px !important;
		}

		/* C. Kunci warna latar tema situs (Terang / Gelap) sejak awal */
		html.idn-early-dark,
		html.idn-early-dark body {
			background-color: #0b0f19 !important;
			color: #f8fafc !important;
		}

		html.idn-early-light,
		html.idn-early-light body {
			background-color: #f8fafc !important;
			color: #0f172a !important;
		}

		/* D. Kunci warna Kertas Baca (Putih / Sepia / AMOLED) di halaman chapter sejak ms ke-0 */
		html[data-idn-paper="white"]:not(.idn-reader-hydrated),
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) body,
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) .wrap,
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) .body-wrap,
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) .site-content,
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) .c-page-content,
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) .c-blog-post,
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) .entry-header,
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) .entry-content {
			background-color: #ffffff !important;
			color: #0f172a !important;
		}
		html[data-idn-paper="white"]:not(.idn-reader-hydrated) #chapter-heading {
			color: #0f172a !important;
		}

		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated),
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) body,
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) .wrap,
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) .body-wrap,
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) .site-content,
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) .c-page-content,
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) .c-blog-post,
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) .entry-header,
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) .entry-content {
			background-color: #f6efe2 !important;
			color: #3b2f24 !important;
		}
		html[data-idn-paper="sepia"]:not(.idn-reader-hydrated) #chapter-heading {
			color: #3b2f24 !important;
		}

		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated),
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) body,
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) .wrap,
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) .body-wrap,
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) .site-content,
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) .c-page-content,
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) .c-blog-post,
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) .entry-header,
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) .entry-content {
			background-color: #050505 !important;
			color: #e4e4e7 !important;
		}
		html[data-idn-paper="amoled"]:not(.idn-reader-hydrated) #chapter-heading {
			color: #f4f4f5 !important;
		}

		/* E. Preferensi tipografi (Aa Tampilan) sejak milidetik ke-0 */
		html.idn-has-reader-prefs:not(.idn-reader-hydrated) .reading-content,
		html.idn-has-reader-prefs:not(.idn-reader-hydrated) .reading-content .text-left {
			font-size: var(--idn-reader-fs) !important;
			line-height: var(--idn-reader-lh) !important;
			font-family: var(--idn-reader-ff) !important;
		}

		html[data-idn-indent="off"]:not(.idn-reader-hydrated) .reading-content p,
		html[data-idn-indent="off"]:not(.idn-reader-hydrated) .reading-content .text-left p {
			text-indent: 0 !important;
		}

		html[data-idn-align="left"]:not(.idn-reader-hydrated) .reading-content p,
		html[data-idn-align="left"]:not(.idn-reader-hydrated) .reading-content .text-left p {
			text-align: left !important;
		}

		html[data-idn-align="justify"]:not(.idn-reader-hydrated) .reading-content p,
		html[data-idn-align="justify"]:not(.idn-reader-hydrated) .reading-content .text-left p {
			text-align: justify !important;
		}

		/* F. Tahan seluruh konten halaman Info Novel (termasuk judul .post-title & tombol panah atas)
		      serta halaman Rak Buku hingga seluruh tata letak + tombol Unduh EPUB selesai terpasang,
		      lalu tampilkan serempak dalam 1 frame tanpa efek fade-in */
		body.idn-novel-info-page:not(.idn-ui-ready) .site-content,
		body.idn-novel-info-page:not(.idn-ui-ready) .profile-manga,
		body.idn-novel-info-page:not(.idn-ui-ready) .go-to-top,
		body.idn-bookshelf-page:not(.idn-ui-ready) .c-page-content .container > .row,
		body.idn-bookshelf-page:not(.idn-ui-ready) .c-page-content .c-page__content {
			visibility: hidden !important;
			animation: idnRevealFallback 0.01s linear 0.45s forwards;
		}

		body.idn-ui-ready .site-content,
		body.idn-ui-ready .profile-manga,
		body.idn-ui-ready .go-to-top,
		body.idn-ui-ready .c-page-content .container > .row,
		body.idn-ui-ready .c-page-content .c-page__content {
			visibility: visible !important;
			opacity: 1 !important;
			transition: none !important;
			animation: none !important;
		}

		@keyframes idnRevealFallback {
			to { visibility: visible; }
		}
	</style>
	<noscript>
		<style>
			body.idn-novel-info-page .site-content,
			body.idn-novel-info-page .profile-manga,
			body.idn-novel-info-page .go-to-top,
			body.idn-bookshelf-page .c-page-content .container > .row,
			body.idn-bookshelf-page .c-page-content .c-page__content {
				visibility: visible !important;
			}
		</style>
	</noscript>
	<script>
	(function() {
		var root = document.documentElement;

		// 1. Kunci Tema Situs (Terang / Gelap) sejak awal
		var mode = '';
		try { mode = localStorage.getItem('idn_site_theme') || ''; } catch (e) {}
		if (mode !== 'light' && mode !== 'dark') {
			var m = document.cookie.match(/(?:^|; )idn_site_theme=([^;]*)/);
			mode = m ? decodeURIComponent(m[1]) : '';
		}
		if (mode === 'dark') {
			root.classList.add('idn-early-dark');
			root.setAttribute('data-idn-theme', 'dark');
		} else if (mode === 'light') {
			root.classList.add('idn-early-light');
			root.setAttribute('data-idn-theme', 'light');
		}

		// 2. Deteksi apakah ini halaman baca chapter (/novel/judul/chapter/)
		var segs = window.location.pathname.replace(/^\/+|\/+$/g, '').split('/');
		var isChapter = segs.length >= 3 && (segs[0] === 'novel' || segs[0] === 'manga') && segs[2] !== 'page';
		var earlyPaper = '';
		var earlyIndent = '';
		var earlyAlign = '';

		if (isChapter) {
			var FONT_MAP = {
				sans: '"Google Sans Flex", "Google Sans", "Inter", -apple-system, BlinkMacSystemFont, sans-serif',
				inter: '"Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
				serif: 'Georgia, "Cambria", "Times New Roman", serif'
			};
			try {
				var rawPrefs = localStorage.getItem('idn_reader_prefs');
				if (rawPrefs) {
					var p = JSON.parse(rawPrefs);
					if (p && typeof p === 'object') {
						var fs = parseInt(p.fontSize, 10);
						if (!isNaN(fs) && fs >= 13 && fs <= 28) {
							root.style.setProperty('--idn-reader-fs', fs + 'px');
						}
						var lh = parseFloat(p.lineHeight);
						if (!isNaN(lh) && lh >= 1.2 && lh <= 2.4) {
							root.style.setProperty('--idn-reader-lh', String(lh));
						}
						if (p.fontFamily && FONT_MAP[p.fontFamily]) {
							root.style.setProperty('--idn-reader-ff', FONT_MAP[p.fontFamily]);
						}
						if (p.paper === 'white' || p.paper === 'sepia' || p.paper === 'amoled') {
							earlyPaper = p.paper;
							root.setAttribute('data-idn-paper', p.paper);
						}
						if (p.textAlign === 'left' || p.textAlign === 'justify') {
							earlyAlign = p.textAlign;
							root.setAttribute('data-idn-align', p.textAlign);
						}
						if (p.textIndent === 'on' || p.textIndent === 'off') {
							earlyIndent = p.textIndent;
							root.setAttribute('data-idn-indent', p.textIndent);
						}
						root.classList.add('idn-has-reader-prefs');
					}
				}
			} catch (e) {}
		}

		// 3. Pasang kelas kertas baca & tema ke <body> SEDETIK setelah tag <body> terbentuk
		function syncBodyEarly() {
			if (!document.body) return false;
			if (mode === 'dark' || mode === 'light') {
				document.body.classList.toggle('text-ui-light', mode === 'dark');
			}
			if (earlyPaper) {
				document.body.classList.add('idn-paper-' + earlyPaper);
			}
			if (earlyIndent) {
				document.body.classList.add('idn-indent-' + earlyIndent);
			}
			if (earlyAlign) {
				document.body.classList.add('idn-align-' + earlyAlign);
			}
			return true;
		}

		if (!syncBodyEarly() && typeof MutationObserver !== 'undefined') {
			var bodyObs = new MutationObserver(function() {
				if (syncBodyEarly()) {
					bodyObs.disconnect();
				}
			});
			bodyObs.observe(root, { childList: true });
		}
	})();
	</script>
	<?php
}

/* ==========================================================================
   3. NAIKKAN HEADER & BUKA TAMPILAN SEREMPAK SETELAH SEMUA ELEMEN HERO SIAP
   ========================================================================== */
add_action( 'wp_footer', 'idnoveland_mark_ui_ready_script', 999 );
function idnoveland_mark_ui_ready_script() {
	if ( is_admin() ) {
		return;
	}
	?>
	<script>
	(function() {
		function finalizeSpontaneousUI() {
			if (!document.body) return;

			var appHeader = document.getElementById('idn-app-header');
			if (appHeader && (appHeader.parentNode !== document.body || document.body.firstElementChild !== appHeader)) {
				document.body.prepend(appHeader);
			}
			document.body.classList.add('idn-header-ready');

			// Di halaman Info Novel, tunggu 1 frame agar skrip Hero & tombol Unduh EPUB selesai masuk sebelum layar dibuka serempak
			if (document.body.classList.contains('idn-novel-info-page')) {
				requestAnimationFrame(function() {
					document.body.classList.add('idn-ui-ready');
				});
			} else {
				document.body.classList.add('idn-ui-ready');
			}

			setTimeout(function() {
				document.documentElement.classList.add('idn-reader-hydrated');
			}, 60);
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', finalizeSpontaneousUI);
		} else {
			finalizeSpontaneousUI();
		}
	})();
	</script>
	<?php
}
