<?php
/**
 * Idnoveland: Jadikan Kartu Statistik Hero Rak Buku (Riwayat, Bookmark, Adegan)
 * sebagai Navigasi Tab Utama & Sembunyikan Baris Tab Pil di Bawahnya.
 * File: madara-child/inc/bookshelf-stat-tabs.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_footer', 'idnoveland_bookshelf_stat_tabs_module', 120 );
function idnoveland_bookshelf_stat_tabs_module() {
	if ( is_admin() ) {
		return;
	}

	$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	if ( strpos( $req_uri, 'user-settings' ) === false ) {
		return;
	}
	?>
	<style id="idn-bookshelf-stat-tabs-css">
		/* 1. Sembunyikan baris tab pil lama secara visual (DOM tetap utuh agar modul lain aman) */
		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-tabs {
			display: none !important;
			height: 0 !important;
			margin: 0 !important;
			padding: 0 !important;
			overflow: hidden !important;
		}

		/* Beri ruang napas antara kartu Hero dan isi panel di bawahnya */
		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-panels {
			margin-top: 16px !important;
		}

		/* 2. Ubah kotak statistik (Riwayat, Bookmark, Adegan) menjadi tombol tab responsif */
		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stats {
			grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
		}

		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab] {
			cursor: pointer !important;
			user-select: none !important;
			-webkit-tap-highlight-color: transparent !important;
			border: 1px solid rgba(255, 255, 255, 0.08) !important;
			background: rgba(255, 255, 255, 0.06) !important;
			transition: background-color 0.18s ease, border-color 0.18s ease, transform 0.14s ease, box-shadow 0.18s ease !important;
		}

		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab]:hover {
			background: rgba(255, 255, 255, 0.12) !important;
			border-color: rgba(255, 255, 255, 0.2) !important;
		}

		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab]:active {
			transform: scale(0.97) !important;
		}

		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab]:focus-visible {
			outline: 2px solid #38bdf8 !important;
			outline-offset: 2px !important;
		}

		/* 3. Status Aktif: Mode Terang (kartu Hero tetap #0f172a -> sorotan putih kontras) */
		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab].is-active {
			background: #ffffff !important;
			border-color: #ffffff !important;
			box-shadow: 0 6px 18px rgba(0, 0, 0, 0.24) !important;
		}

		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab].is-active strong {
			color: #0f172a !important;
		}

		body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab].is-active span {
			color: #334155 !important;
			font-weight: 700 !important;
		}

		/* 4. Status Aktif: Mode Gelap (body.text-ui-light -> aksen biru langit Idnoveland) */
		body.idn-bookshelf-page.text-ui-light #idn-bookshelf-app .idn-bs-stat[data-stat-tab].is-active {
			background: #38bdf8 !important;
			border-color: #38bdf8 !important;
			box-shadow: 0 6px 18px rgba(56, 189, 248, 0.28) !important;
		}

		body.idn-bookshelf-page.text-ui-light #idn-bookshelf-app .idn-bs-stat[data-stat-tab].is-active strong,
		body.idn-bookshelf-page.text-ui-light #idn-bookshelf-app .idn-bs-stat[data-stat-tab].is-active span {
			color: #0f172a !important;
			font-weight: 800 !important;
		}

		@media (min-width: 768px) {
			body.idn-bookshelf-page #idn-bookshelf-app .idn-bs-stat[data-stat-tab] {
				min-width: 96px;
			}
		}
	</style>
	<script id="idn-bookshelf-stat-tabs-js">
	(function () {
		'use strict';

		var STAT_MAP = [
			{ numId: 'idn-stat-history', tab: 'history' },
			{ numId: 'idn-stat-bookmark', tab: 'bookmark' },
			{ numId: 'idn-stat-notes', tab: 'scenes' }
		];

		function bindStatTabs() {
			var app = document.getElementById('idn-bookshelf-app');
			if (!app) return false;
			if (app.dataset.idnStatTabsReady === '1') return true;

			var boundStats = [];

			STAT_MAP.forEach(function (item) {
				var numEl = document.getElementById(item.numId);
				var statBox = numEl ? numEl.closest('.idn-bs-stat') : null;
				if (!statBox) return;

				statBox.setAttribute('data-stat-tab', item.tab);
				statBox.setAttribute('role', 'tab');
				statBox.setAttribute('tabindex', '0');

				var triggerTab = function () {
					var nativeBtn = app.querySelector('.idn-bs-tab[data-bs-tab="' + item.tab + '"]');
					if (nativeBtn) {
						nativeBtn.click();
					}
					syncActiveState();
				};

				statBox.addEventListener('click', triggerTab);
				statBox.addEventListener('keydown', function (e) {
					if (e.key === 'Enter' || e.key === ' ') {
						e.preventDefault();
						triggerTab();
					}
				});

				boundStats.push({ el: statBox, tab: item.tab });
			});

			if (!boundStats.length) return false;

			function syncActiveState() {
				var activeTabBtn = app.querySelector('.idn-bs-tab.is-active');
				var activeName = activeTabBtn ? activeTabBtn.getAttribute('data-bs-tab') : '';

				boundStats.forEach(function (entry) {
					var isActive = (entry.tab === activeName);
					entry.el.classList.toggle('is-active', isActive);
					entry.el.setAttribute('aria-selected', isActive ? 'true' : 'false');
				});
			}

			// Pantau perubahan status tab asli agar indikator aktif selalu sinkron
			var tabsWrap = app.querySelector('.idn-bs-tabs');
			if (tabsWrap) {
				var tabObserver = new MutationObserver(syncActiveState);
				tabObserver.observe(tabsWrap, {
					subtree: true,
					attributes: true,
					attributeFilter: ['class']
				});
			}

			syncActiveState();
			app.dataset.idnStatTabsReady = '1';
			return true;
		}

		function init() {
			if (!bindStatTabs()) {
				var obs = new MutationObserver(function () {
					if (bindStatTabs()) {
						obs.disconnect();
					}
				});
				obs.observe(document.body, { childList: true, subtree: true });
			}
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', init);
		} else {
			init();
		}
	})();
	</script>
	<?php
}