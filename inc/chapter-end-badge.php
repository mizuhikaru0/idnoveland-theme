<?php
/**
 * Idnoveland: Label "END" Otomatis di Chapter Terakhir Novel Tamat
 * Cakupan: Beranda (Rilis Terbaru & Novel Tamat), Jelajah/Katalog/Arsip,
 *          Info Novel, Halaman Baca (Judul & Laci Daftar Chapter), dan Rak Buku (Bookmark).
 * File: madara-child/inc/chapter-end-badge.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_footer', 'idnoveland_completed_chapter_end_badge', 106 );
function idnoveland_completed_chapter_end_badge() {
	if ( is_admin() ) {
		return;
	}

	$is_completed_single = false;
	$latest_ch_slug      = '';

	if ( is_singular( 'wp-manga' ) ) {
		$post_id = get_the_ID();
		$status  = (string) get_post_meta( $post_id, '_wp_manga_status', true );

		if ( $status === 'end' ) {
			$is_completed_single = true;

			global $wpdb;
			$ch_table = $wpdb->prefix . 'manga_chapters';
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) === $ch_table ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT chapter_name, chapter_slug, date FROM {$ch_table} WHERE post_id = %d",
						$post_id
					)
				);
				if ( ! empty( $rows ) ) {
					usort( $rows, function ( $a, $b ) {
						$cmp = strnatcasecmp( (string) $b->chapter_name, (string) $a->chapter_name );
						return $cmp !== 0 ? $cmp : strcmp( (string) $b->date, (string) $a->date );
					} );
					$latest_ch_slug = (string) $rows[0]->chapter_slug;
				}
			}
		}
	}

	$cfg = array(
		'isCompletedSingle' => $is_completed_single,
		'latestChSlug'      => $latest_ch_slug,
	);
	?>
	<style id="idn-end-badge-css">
		/* Lencana END standar (Daftar Chapter Info Novel & Judul Halaman Baca) */
		.idn-end-tag {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			margin-left: 6px;
			padding: 2px 6px;
			border-radius: 5px;
			background: #2563eb;
			color: #ffffff !important;
			font-size: 10px;
			font-weight: 800;
			letter-spacing: 0.45px;
			line-height: 1.25;
			text-transform: uppercase;
			vertical-align: middle;
			flex-shrink: 0;
		}

		/* Versi ringkas untuk pil kartu Beranda, Katalog, Bookmark & Laci Chapter */
		.idn-end-tag--sm {
			margin-left: 5px;
			padding: 1.5px 5px;
			border-radius: 4px;
			font-size: 9px;
			letter-spacing: 0.35px;
			line-height: 1.2;
		}

		/* Pastikan nama chapter di kartu tetap rapi & lencana END tidak terpotong di layar HP */
		.idn-ch-pill__name.idn-has-end {
			display: inline-flex !important;
			align-items: center;
			min-width: 0;
			max-width: 100%;
		}

		.idn-ch-pill__name.idn-has-end .idn-ch-pill__txt {
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
		}

		/* Mode Gelap & AMOLED */
		body.text-ui-light .idn-end-tag,
		body.idn-paper-amoled .idn-end-tag {
			background: #3b82f6;
			color: #ffffff !important;
		}

		/* Mode Kertas Sepia */
		body.idn-paper-sepia .idn-end-tag {
			background: #1d4ed8;
			color: #ffffff !important;
		}
	</style>
	<script id="idn-end-badge-js">
	(function () {
		var cfg = <?php echo wp_json_encode( $cfg ); ?>;

		function makeEndBadge(isSmall) {
			var span = document.createElement('span');
			span.className = isSmall ? 'idn-end-tag idn-end-tag--sm' : 'idn-end-tag';
			span.textContent = 'END';
			return span;
		}

		function urlMatchesSlug(href, slug) {
			if (!href || !slug) return false;
			try {
				var p = new URL(href, window.location.origin).pathname.replace(/\/+$/, '');
				var parts = p.split('/');
				return parts[parts.length - 1].toLowerCase() === slug.toLowerCase();
			} catch (e) {
				return false;
			}
		}

		// 1. Kartu Novel di Beranda (Rilis Terbaru & Novel Tamat) + Katalog / Jelajah / Arsip
		function tagGridCards() {
			var cards = document.querySelectorAll('.idn-card');
			cards.forEach(function (card) {
				if (!card.querySelector('.idn-card__badge.is-completed')) return;

				var firstPill = card.querySelector('.idn-card__chapters .idn-ch-pill');
				if (!firstPill) return;

				var nameEl = firstPill.querySelector('.idn-ch-pill__name');
				if (!nameEl || nameEl.querySelector('.idn-end-tag')) return;

				var rawText = (nameEl.textContent || '').trim();
				if (!rawText || rawText.toLowerCase() === 'lihat detail') return;

				// Di bagian Novel Tamat, ringkas "Tamat • Chapter 37" jadi "Chapter 37 [END]"
				rawText = rawText.replace(/^Tamat\s*[•·-]\s*/i, '');

				nameEl.textContent = '';
				var txtSpan = document.createElement('span');
				txtSpan.className = 'idn-ch-pill__txt';
				txtSpan.textContent = rawText;
				nameEl.appendChild(txtSpan);
				nameEl.appendChild(makeEndBadge(true));
				nameEl.classList.add('idn-has-end');
			});
		}

		// 2. Halaman Rak Buku (/user-settings/) — Tab Bookmark
		function tagBookmarkCards() {
			var bmCards = document.querySelectorAll('.idn-bm-card');
			bmCards.forEach(function (card) {
				if (!card.querySelector('.idn-bm-status.is-done')) return;
				var latestEl = card.querySelector('.idn-bm-card__ch');
				if (!latestEl || latestEl.querySelector('.idn-end-tag')) return;
				latestEl.appendChild(makeEndBadge(true));
			});
		}

		// 3. Halaman Info Novel (LATEST NOVEL RELEASES)
		function tagNovelInfoChapters() {
			if (!cfg.isCompletedSingle || document.querySelector('.reading-content')) return;

			var wrap = document.querySelector('.listing-chapters_wrap');
			if (!wrap || wrap.dataset.idnEndTagged === '1') return;

			var items = wrap.querySelectorAll('ul.main.version-chap > li.wp-manga-chapter, ul.version-chap > li.wp-manga-chapter');
			if (!items.length) return;

			var targetLink = null;
			if (cfg.latestChSlug) {
				for (var i = 0; i < items.length; i++) {
					var a = items[i].querySelector(':scope > a') || items[i].querySelector('a');
					if (a && urlMatchesSlug(a.href, cfg.latestChSlug)) {
						targetLink = a;
						break;
					}
				}
			}
			if (!targetLink) {
				targetLink = items[0].querySelector(':scope > a') || items[0].querySelector('a');
			}
			if (!targetLink) return;

			if (!targetLink.querySelector('.idn-end-tag')) {
				var badge = makeEndBadge(false);
				var readTag = targetLink.querySelector('.idn-read-tag');
				if (readTag) {
					targetLink.insertBefore(badge, readTag);
				} else {
					targetLink.appendChild(badge);
				}
			}

			wrap.dataset.idnEndTagged = '1';
		}

		// 4. Halaman Baca Chapter (Judul Bab Terakhir & Laci Daftar Chapter)
		function tagReaderEnd() {
			if (!cfg.isCompletedSingle || !document.querySelector('.reading-content')) return;

			// A. Judul Chapter di atas isi cerita jika sedang membuka bab terakhir
			if (cfg.latestChSlug && urlMatchesSlug(window.location.href, cfg.latestChSlug)) {
				var heading = document.querySelector('#chapter-heading');
				if (heading && !heading.querySelector('.idn-end-tag')) {
					heading.appendChild(makeEndBadge(false));
				}
			}

			// B. Laci Daftar Chapter (☰ Daftar) saat dibuka
			if (cfg.latestChSlug) {
				var drawerLinks = document.querySelectorAll('#idn-cd-list a, .idn-cd-list a, .idn-quick-chap-list a');
				drawerLinks.forEach(function (link) {
					if (!urlMatchesSlug(link.href, cfg.latestChSlug)) return;
					if (link.querySelector('.idn-end-tag')) return;
					var titleBox = link.querySelector('.idn-cd-item__title, .idn-cd-title') || link;
					titleBox.appendChild(makeEndBadge(true));
				});
			}
		}

		function runAll() {
			tagGridCards();
			tagBookmarkCards();
			tagNovelInfoChapters();
			tagReaderEnd();
		}

		var scheduled = false;
		function scheduleRun() {
			if (scheduled) return;
			scheduled = true;
			requestAnimationFrame(function () {
				scheduled = false;
				runAll();
			});
		}

		function init() {
			runAll();
			var obs = new MutationObserver(scheduleRun);
			obs.observe(document.body, { childList: true, subtree: true });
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