<?php
/**
 * Idnoveland: Perbaikan Posisi App Header, Kunci Mode Terang/Gelap Lintas Halaman & Sync Footer
 * File: madara-child/inc/header-theme-fix.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* 1. Sinkronkan body_class dari sisi server (cookie) agar halaman non-cache langsung sesuai pilihan user */
add_filter( 'body_class', 'idnoveland_lock_body_theme_class', 999 );
function idnoveland_lock_body_theme_class( $classes ) {
	if ( is_admin() || empty( $_COOKIE['idn_site_theme'] ) ) {
		return $classes;
	}
	$pref = sanitize_key( wp_unslash( $_COOKIE['idn_site_theme'] ) );
	if ( $pref === 'light' ) {
		$classes = array_values( array_diff( $classes, array( 'text-ui-light' ) ) );
	} elseif ( $pref === 'dark' ) {
		if ( ! in_array( 'text-ui-light', $classes, true ) ) {
			$classes[] = 'text-ui-light';
		}
	}
	return $classes;
}

/* 2. Terapkan kunci Mode Terang/Gelap SEBELUM halaman selesai dirender (anti kedip & kebal cache) */
add_action( 'wp_head', 'idnoveland_early_theme_lock_script', 1 );
function idnoveland_early_theme_lock_script() {
	?>
	<script>
	(function() {
		var STORAGE_KEY = 'idn_site_theme';

		function getCookie(name) {
			var match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
			return match ? decodeURIComponent(match[1]) : '';
		}

		function readSavedTheme() {
			var val = '';
			try { val = localStorage.getItem(STORAGE_KEY) || ''; } catch (e) {}
			if (val !== 'light' && val !== 'dark') {
				val = getCookie(STORAGE_KEY);
			}
			return (val === 'light' || val === 'dark') ? val : '';
		}

		function applyThemeToDOM(mode, persist) {
			if (mode !== 'light' && mode !== 'dark') return;

			if (persist) {
				try { localStorage.setItem(STORAGE_KEY, mode); } catch (e) {}
				document.cookie = STORAGE_KEY + '=' + mode + '; path=/; max-age=31536000; SameSite=Lax';
				document.cookie = 'wpmanga-reading-contrast=' + mode + '; path=/; max-age=31536000; SameSite=Lax';
			}

			document.documentElement.setAttribute('data-idn-theme', mode);

			if (document.body) {
				document.body.classList.toggle('text-ui-light', mode === 'dark');
			}

			// Selaraskan warna bar status browser HP
			var metaTheme = document.querySelector('meta[name="theme-color"]');
			if (!metaTheme) {
				metaTheme = document.createElement('meta');
				metaTheme.name = 'theme-color';
				document.head.appendChild(metaTheme);
			}
			metaTheme.content = (mode === 'dark') ? '#0f172a' : '#ffffff';
		}

		window.__idnApplyTheme = applyThemeToDOM;
		window.__idnReadSavedTheme = readSavedTheme;

		var saved = readSavedTheme();
		if (saved) {
			applyThemeToDOM(saved, false);

			// Terapkan seketika saat <body> mulai terbentuk agar tidak sempat berkedip ke mode gelap
			if (!document.body && typeof MutationObserver !== 'undefined') {
				var bodyObs = new MutationObserver(function() {
					if (document.body) {
						applyThemeToDOM(saved, false);
						bodyObs.disconnect();
					}
				});
				bodyObs.observe(document.documentElement, { childList: true });
			}
		}
	})();
	</script>
	<?php
}

/* 3. Pindahkan App Header ke puncak <body> & ambil alih klik tombol Mode Terang/Gelap agar terkunci */
add_action( 'wp_footer', 'idnoveland_header_position_and_toggle_fix', 999 );
function idnoveland_header_position_and_toggle_fix() {
	?>
	<script>
	(function() {
		function syncHeaderAndTheme() {
			// A. Pindahkan #idn-app-header ke posisi paling atas <body>
			var appHeader = document.getElementById('idn-app-header');
			if (appHeader && document.body) {
				if (appHeader.parentNode !== document.body || document.body.firstElementChild !== appHeader) {
					document.body.prepend(appHeader);
				}
				appHeader.classList.add('is-positioned');
			}

			// B. Pastikan mode warna yang tersimpan tetap terkunci (melawan skrip bawaan Madara)
			if (typeof window.__idnReadSavedTheme === 'function' && typeof window.__idnApplyTheme === 'function') {
				var saved = window.__idnReadSavedTheme();
				if (saved) {
					window.__idnApplyTheme(saved, false);
				}
			}
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', syncHeaderAndTheme);
		} else {
			syncHeaderAndTheme();
		}

		// Cek ulang setelah seluruh skrip Madara selesai dimuat
		window.addEventListener('load', function() {
			if (typeof window.__idnReadSavedTheme === 'function' && typeof window.__idnApplyTheme === 'function') {
				var saved = window.__idnReadSavedTheme();
				if (saved) {
					window.__idnApplyTheme(saved, false);
				}
			}
		});

		// Tangkap klik tombol #idn-theme-toggle-btn pada fase capture agar mengalahkan listener lama
		document.addEventListener('click', function(e) {
			var btn = e.target && e.target.closest ? e.target.closest('#idn-theme-toggle-btn') : null;
			if (!btn) return;

			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();

			var isDarkNow = document.body.classList.contains('text-ui-light');
			var nextMode = isDarkNow ? 'light' : 'dark';

			if (typeof window.__idnApplyTheme === 'function') {
				window.__idnApplyTheme(nextMode, true);
			}
		}, true);
	})();
	</script>
	<?php
}