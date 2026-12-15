<?php
/**
 * Idnoveland: Pengurutan Chapter Numerik Murni (Terbesar -> Terkecil)
 * - Mengabaikan perbedaan awalan "Bab", "Chapter", "Ch.", "Episode", dsb.
 * - Berlaku otomatis di Halaman Depan, Katalog/Jelajah, Halaman Info Novel & Laci Daftar Halaman Baca
 * File: madara-child/inc/chapter-numeric-sort.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. HELPER EKSTRAK ANGKA CHAPTER & PEMBANDING NUMERIK MURNI (PHP)
   ========================================================================== */
if ( ! function_exists( 'idnoveland_extract_chapter_sort_meta' ) ) {
	function idnoveland_extract_chapter_sort_meta( $chapter_name ) {
		$s = trim( wp_strip_all_tags( (string) $chapter_name ) );

		$num = -2.0;
		$sub = 0.0;

		// 1. Prioritas utama: angka setelah kata kunci Chapter / Bab / Ch. / Episode
		if ( preg_match( '/(?:chapter|bab|ch\.?|chap\.?|episode|ep\.?)\s*#?\s*(\d+(?:\.\d+)?)/i', $s, $m ) ) {
			$num = (float) $m[1];
		} elseif ( preg_match( '/\bprolog(?:ue)?\b/i', $s ) ) {
			// Prolog diletakkan paling awal (di bawah Bab 1)
			$num = -1.0;
		} elseif ( preg_match( '/(\d+(?:\.\d+)?)/', $s, $m2 ) ) {
			// Fallback: angka pertama yang ditemukan
			$num = (float) $m2[1];
		} elseif ( preg_match( '/\bepilog(?:ue)?\b/i', $s ) ) {
			// Epilog tanpa angka diletakkan paling akhir
			$num = 9999999.0;
		}

		// Sub-bagian opsional seperti "Part 2", "Bagian 2", atau "(2)"
		if ( preg_match( '/(?:part|bagian)\s*(\d+(?:\.\d+)?)|\((\d+(?:\.\d+)?)\)/i', $s, $sm ) ) {
			$sub = (float) ( $sm[1] !== '' ? $sm[1] : $sm[2] );
		}

		return array(
			'num' => $num,
			'sub' => $sub,
		);
	}
}

if ( ! function_exists( 'idnoveland_compare_chapters_desc' ) ) {
	function idnoveland_compare_chapters_desc( $a, $b ) {
		$name_a = is_object( $a ) ? (string) ( $a->chapter_name ?? '' ) : (string) ( $a['chapter_name'] ?? '' );
		$name_b = is_object( $b ) ? (string) ( $b->chapter_name ?? '' ) : (string) ( $b['chapter_name'] ?? '' );

		$ma = idnoveland_extract_chapter_sort_meta( $name_a );
		$mb = idnoveland_extract_chapter_sort_meta( $name_b );

		// 1. Nomor chapter terbesar di atas (1261 > 551 > 550)
		if ( $ma['num'] !== $mb['num'] ) {
			return ( $mb['num'] <=> $ma['num'] );
		}

		// 2. Sub-bagian terbesar di atas (Part 2 > Part 1)
		if ( $ma['sub'] !== $mb['sub'] ) {
			return ( $mb['sub'] <=> $ma['sub'] );
		}

		// 3. Jika nomor sama persis (mis. dua Bab 550), yang tanggalnya lebih baru di atas
		$date_a = is_object( $a ) ? (string) ( $a->date ?? '' ) : (string) ( $a['date'] ?? '' );
		$date_b = is_object( $b ) ? (string) ( $b->date ?? '' ) : (string) ( $b['date'] ?? '' );
		$dcmp   = strcmp( $date_b, $date_a );
		if ( $dcmp !== 0 ) {
			return $dcmp;
		}

		$id_a = is_object( $a ) ? (int) ( $a->chapter_id ?? 0 ) : (int) ( $a['chapter_id'] ?? 0 );
		$id_b = is_object( $b ) ? (int) ( $b->chapter_id ?? 0 ) : (int) ( $b['chapter_id'] ?? 0 );
		return ( $id_b <=> $id_a );
	}
}

/* ==========================================================================
   2. OVERRIDE idnoveland_get_latest_chapters (HALAMAN DEPAN & KATALOG/JELAJAH)
   Berjalan sebelum front-page.php & archive-wp-manga.php dimuat
   ========================================================================== */
if ( ! function_exists( 'idnoveland_get_latest_chapters' ) ) {
	function idnoveland_get_latest_chapters( $post_id, $limit = 2 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'manga_chapters';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array();
		}

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT chapter_id, chapter_name, chapter_slug, date FROM `{$table}` WHERE post_id = %d",
				absint( $post_id )
			)
		);

		if ( empty( $results ) ) {
			return array();
		}

		usort( $results, 'idnoveland_compare_chapters_desc' );
		return array_slice( $results, 0, absint( $limit ) );
	}
}

/* ==========================================================================
   3. URUTKAN DAFTAR CHAPTER HALAMAN INFO NOVEL & DROPDOWN READER (PRIORITY 20)
   Berjalan SEBELUM idnoveland_chapter_list_enhancer (100) & Reader Script (99)
   sehingga Pagination, Pencarian & Tombol "Terbaru ↕ Awal" langsung sinkron
   ========================================================================== */
add_action( 'wp_footer', 'idnoveland_numeric_chapter_list_sort_script', 20 );
function idnoveland_numeric_chapter_list_sort_script() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	?>
	<script id="idn-numeric-chapter-sort-js">
	(function () {
		'use strict';

		function extractNumMeta(rawText) {
			var s = String(rawText || '').replace(/\bDibaca\b/gi, '').trim();
			var num = -2;
			var sub = 0;

			var m = s.match(/(?:chapter|bab|ch\.?|chap\.?|episode|ep\.?)\s*#?\s*(\d+(?:\.\d+)?)/i);
			if (m) {
				num = parseFloat(m[1]);
			} else if (/\bprolog(?:ue)?\b/i.test(s)) {
				num = -1;
			} else {
				var m2 = s.match(/(\d+(?:\.\d+)?)/);
				if (m2) {
					num = parseFloat(m2[1]);
				} else if (/\bepilog(?:ue)?\b/i.test(s)) {
					num = 9999999;
				}
			}

			var sm = s.match(/(?:part|bagian)\s*(\d+(?:\.\d+)?)|\((\d+(?:\.\d+)?)\)/i);
			if (sm) {
				sub = parseFloat(sm[1] || sm[2]) || 0;
			}

			return { num: num, sub: sub };
		}

		function compareDesc(a, b) {
			if (a.meta.num !== b.meta.num) return b.meta.num - a.meta.num;
			if (a.meta.sub !== b.meta.sub) return b.meta.sub - a.meta.sub;
			return a.idx - b.idx;
		}

		// A. Urutkan daftar chapter di Halaman Info Novel (LATEST NOVEL RELEASES)
		function sortNovelChapterLists() {
			var lists = document.querySelectorAll('.listing-chapters_wrap ul.main.version-chap, .listing-chapters_wrap ul.version-chap');
			if (!lists.length) return false;

			var sortedAny = false;
			lists.forEach(function (ul) {
				if (ul.dataset.idnNumSorted === '1') return;
				var items = Array.from(ul.querySelectorAll(':scope > li.wp-manga-chapter'));
				if (items.length < 2) return;

				var mapped = items.map(function (li, idx) {
					var a = li.querySelector('a');
					var label = a ? a.textContent : li.textContent;
					return { el: li, idx: idx, meta: extractNumMeta(label) };
				});

				mapped.sort(compareDesc);
				mapped.forEach(function (entry) {
					ul.appendChild(entry.el);
				});

				ul.dataset.idnNumSorted = '1';
				sortedAny = true;
			});
			return sortedAny;
		}

		// B. Urutkan dropdown chapter di Halaman Baca (untuk Laci "☰ Daftar")
		function sortReaderChapterSelects() {
			var selects = document.querySelectorAll('select.single-chapter-select, .wp-manga-nav select, .select-view select');
			selects.forEach(function (sel) {
				if (sel.dataset.idnNumSorted === '1') return;
				var opts = Array.from(sel.options || []);
				if (opts.length < 2) return;

				var selectedOpt = opts.find(function (o) { return o.selected; }) || null;
				var mapped = opts.map(function (opt, idx) {
					return { el: opt, idx: idx, meta: extractNumMeta(opt.textContent) };
				});

				mapped.sort(compareDesc);
				mapped.forEach(function (entry) {
					sel.appendChild(entry.el);
				});

				if (selectedOpt) {
					selectedOpt.selected = true;
					sel.value = selectedOpt.value;
				}
				sel.dataset.idnNumSorted = '1';
			});
		}

		function runSort() {
			sortNovelChapterLists();
			sortReaderChapterSelects();
		}

		document.addEventListener('DOMContentLoaded', function () {
			runSort();

			// Pantau jika daftar chapter dimuat belakangan lewat AJAX Madara
			if (!document.querySelector('.listing-chapters_wrap ul.version-chap[data-idn-num-sorted="1"]') && typeof MutationObserver !== 'undefined') {
				var obs = new MutationObserver(function () {
					if (sortNovelChapterLists()) {
						obs.disconnect();
					}
				});
				obs.observe(document.body, { childList: true, subtree: true });
			}
		});
	})();
	</script>
	<?php
}