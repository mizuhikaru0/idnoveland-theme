<?php
/**
 * Idnoveland: Laci Daftar Chapter Langsung di Halaman Baca (Gaya Meionovels)
 * - Mengambil daftar chapter langsung dari DB via AJAX (tahan LiteSpeed Cache, tanpa ketergantungan <select> Madara)
 * - Urutan numerik murni, pencarian lintas semua bab, pengelompokan rentang per 100 bab, & penanda sedang dibaca
 * File: madara-child/inc/reader-chapter-drawer.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. MUAT ASET CSS & JS KHUSUS HALAMAN NOVEL / BACA CHAPTER
   ========================================================================== */
add_action( 'wp_enqueue_scripts', 'idnoveland_enqueue_reader_chapter_drawer', 35 );
function idnoveland_enqueue_reader_chapter_drawer() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}

	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	$css_path = $dir . '/assets/css/reader-chapter-drawer.css';
	$js_path  = $dir . '/assets/js/reader-chapter-drawer.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style(
			'idn-reader-chapter-drawer',
			$uri . '/assets/css/reader-chapter-drawer.css',
			array(),
			filemtime( $css_path )
		);
	}

	if ( file_exists( $js_path ) ) {
		wp_enqueue_script(
			'idn-reader-chapter-drawer',
			$uri . '/assets/js/reader-chapter-drawer.js',
			array(),
			filemtime( $js_path ),
			true
		);

		$manga_id = get_the_ID();
		wp_localize_script(
			'idn-reader-chapter-drawer',
			'IDN_READER_TOC',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'mangaId'    => absint( $manga_id ),
				'novelTitle' => html_entity_decode( get_the_title( $manga_id ), ENT_QUOTES, 'UTF-8' ),
				'novelUrl'   => get_permalink( $manga_id ),
			)
		);
	}
}

/* ==========================================================================
   2. HELPER EKSTRAK ANGKA CHAPTER (SINKRON DENGAN chapter-numeric-sort.php)
   ========================================================================== */
if ( ! function_exists( 'idnoveland_toc_extract_num_meta' ) ) {
	function idnoveland_toc_extract_num_meta( $chapter_name ) {
		if ( function_exists( 'idnoveland_extract_chapter_sort_meta' ) ) {
			return idnoveland_extract_chapter_sort_meta( $chapter_name );
		}

		$s   = trim( wp_strip_all_tags( (string) $chapter_name ) );
		$num = -2.0;
		$sub = 0.0;

		if ( preg_match( '/(?:chapter|bab|ch\.?|chap\.?|episode|ep\.?)\s*#?\s*(\d+(?:\.\d+)?)/i', $s, $m ) ) {
			$num = (float) $m[1];
		} elseif ( preg_match( '/\bprolog(?:ue)?\b/i', $s ) ) {
			$num = -1.0;
		} elseif ( preg_match( '/(\d+(?:\.\d+)?)/', $s, $m2 ) ) {
			$num = (float) $m2[1];
		} elseif ( preg_match( '/\bepilog(?:ue)?\b/i', $s ) ) {
			$num = 9999999.0;
		}

		if ( preg_match( '/(?:part|bagian)\s*(\d+(?:\.\d+)?)|\((\d+(?:\.\d+)?)\)/i', $s, $sm ) ) {
			$sub = (float) ( isset( $sm[1] ) && $sm[1] !== '' ? $sm[1] : ( $sm[2] ?? 0 ) );
		}

		return array(
			'num' => $num,
			'sub' => $sub,
		);
	}
}

/* ==========================================================================
   3. ENDPOINT AJAX PUBLIK DAFTAR CHAPTER (TAHAN LITESPEED CACHE)
   ========================================================================== */
add_action( 'wp_ajax_idn_reader_toc', 'idnoveland_ajax_reader_toc' );
add_action( 'wp_ajax_nopriv_idn_reader_toc', 'idnoveland_ajax_reader_toc' );
function idnoveland_ajax_reader_toc() {
	global $wpdb;

	$manga_id = isset( $_REQUEST['manga_id'] ) ? absint( $_REQUEST['manga_id'] ) : 0;
	if ( $manga_id <= 0 || get_post_type( $manga_id ) !== 'wp-manga' || get_post_status( $manga_id ) !== 'publish' ) {
		wp_send_json_error( array( 'message' => 'Novel tidak ditemukan.' ), 404 );
	}

	$table = $wpdb->prefix . 'manga_chapters';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		wp_send_json_error( array( 'message' => 'Tabel chapter belum tersedia.' ), 500 );
	}

	// Cek aman apakah kolom chapter_name_extend & chapter_status tersedia di tabel
	$has_extend = (bool) $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'chapter_name_extend'" );
	$has_status = (bool) $wpdb->get_var( "SHOW COLUMNS FROM `{$table}` LIKE 'chapter_status'" );

	$select_cols = 'chapter_id, chapter_name, chapter_slug, date';
	if ( $has_extend ) {
		$select_cols .= ', chapter_name_extend';
	}

	$where_sql = "WHERE post_id = %d AND chapter_slug != ''";
	if ( $has_status ) {
		$where_sql .= " AND (chapter_status IS NULL OR chapter_status = '' OR chapter_status = 1)";
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT {$select_cols} FROM `{$table}` {$where_sql}",
			$manga_id
		)
	);

	$novel_url = trailingslashit( get_permalink( $manga_id ) );
	$chapters  = array();

	if ( ! empty( $rows ) ) {
		// Urutkan numerik murni dari kecil ke besar (Prolog -> Chapter 1 -> ... -> Chapter terakhir)
		usort(
			$rows,
			function ( $a, $b ) {
				$ma = idnoveland_toc_extract_num_meta( $a->chapter_name );
				$mb = idnoveland_toc_extract_num_meta( $b->chapter_name );

				if ( $ma['num'] !== $mb['num'] ) {
					return ( $ma['num'] <=> $mb['num'] );
				}
				if ( $ma['sub'] !== $mb['sub'] ) {
					return ( $ma['sub'] <=> $mb['sub'] );
				}

				$dcmp = strcmp( (string) ( $a->date ?? '' ), (string) ( $b->date ?? '' ) );
				if ( $dcmp !== 0 ) {
					return $dcmp;
				}
				return ( (int) $a->chapter_id <=> (int) $b->chapter_id );
			}
		);

		foreach ( $rows as $row ) {
			$name = trim( html_entity_decode( wp_strip_all_tags( (string) $row->chapter_name ), ENT_QUOTES, 'UTF-8' ) );
			$ext  = $has_extend ? trim( html_entity_decode( wp_strip_all_tags( (string) ( $row->chapter_name_extend ?? '' ) ), ENT_QUOTES, 'UTF-8' ) ) : '';
			$ext  = ltrim( $ext, "-–—: \t" );
			$slug = trim( (string) $row->chapter_slug, '/' );
			$meta = idnoveland_toc_extract_num_meta( $name );

			$chapters[] = array(
				'id'   => (int) $row->chapter_id,
				'name' => $name,
				'ext'  => $ext,
				'slug' => $slug,
				'url'  => $novel_url . $slug . '/',
				'num'  => $meta['num'],
			);
		}
	}

	wp_send_json_success(
		array(
			'novelTitle' => html_entity_decode( get_the_title( $manga_id ), ENT_QUOTES, 'UTF-8' ),
			'novelUrl'   => $novel_url,
			'total'      => count( $chapters ),
			'chapters'   => $chapters,
		)
	);
}