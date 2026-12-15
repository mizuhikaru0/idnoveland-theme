<?php
/**
 * Idnoveland: Quick Publish Pro (Khusus Admin)
 * - Buat / Update Novel Instan dari Teks Metadata Gemini (madara-novel-metadata)
 * - Update Chapter Cepat (Single & Multi-Chapter / Batch AJAX)
 * File: madara-child/inc/admin-quick-publish.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. MENU DASHBOARD WP ADMIN & ENQUEUE ASET KHUSUS HALAMAN INI
   ========================================================================== */
add_action( 'admin_menu', 'idn_qp_register_admin_menu' );
function idn_qp_register_admin_menu() {
	add_menu_page(
		'Quick Publish Novel & Chapter',
		'⚡ Quick Publish',
		'edit_posts',
		'idn-quick-publish',
		'idn_qp_render_admin_page',
		'dashicons-superhero-alt',
		26
	);
}

add_action( 'admin_enqueue_scripts', 'idn_qp_enqueue_assets' );
function idn_qp_enqueue_assets( $hook ) {
	if ( $hook !== 'toplevel_page_idn-quick-publish' ) {
		return;
	}

	wp_enqueue_media();

	$css_path = get_stylesheet_directory() . '/assets/css/admin-quick-publish.css';
	$js_path  = get_stylesheet_directory() . '/assets/js/admin-quick-publish.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style(
			'idn-quick-publish-css',
			get_stylesheet_directory_uri() . '/assets/css/admin-quick-publish.css',
			array(),
			filemtime( $css_path )
		);
	}

	if ( file_exists( $js_path ) ) {
		wp_enqueue_script(
			'idn-quick-publish-js',
			get_stylesheet_directory_uri() . '/assets/js/admin-quick-publish.js',
			array(),
			filemtime( $js_path ),
			true
		);

		wp_localize_script(
			'idn-quick-publish-js',
			'IDN_QP',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'idn_qp_nonce' ),
				'editBase'=> admin_url( 'post.php?action=edit&post=' ),
			)
		);
	}
}

/* ==========================================================================
   2. HELPER INTERNAL: KONVERSI MARKDOWN, COVER SIDELOAD & DATABASE MADARA
   ========================================================================== */
function idn_qp_get_novels_list() {
	$posts = get_posts(
		array(
			'post_type'      => 'wp-manga',
			'post_status'    => array( 'publish', 'draft', 'pending', 'future' ),
			'posts_per_page' => -1,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		)
	);

	$list = array();
	foreach ( $posts as $p ) {
		$list[] = array(
			'id'     => (int) $p->ID,
			'title'  => (string) $p->post_title,
			'status' => (string) $p->post_status,
			'url'    => get_permalink( $p->ID ),
		);
	}
	return $list;
}

function idn_qp_normalize_status( $raw ) {
	$s = strtolower( trim( (string) $raw ) );
	if ( strpos( $s, 'complete' ) !== false || strpos( $s, 'tamat' ) !== false || $s === 'end' || strpos( $s, 'finish' ) !== false ) {
		return 'end';
	}
	if ( strpos( $s, 'hiatus' ) !== false || strpos( $s, 'hold' ) !== false ) {
		return 'on-hold';
	}
	if ( strpos( $s, 'cancel' ) !== false || strpos( $s, 'drop' ) !== false ) {
		return 'canceled';
	}
	return 'on-going';
}

function idn_qp_split_csv_clean( $raw ) {
	$parts = preg_split( '/\s*[,;]\s*/u', (string) $raw );
	$out   = array();
	$seen  = array();
	foreach ( (array) $parts as $item ) {
		$item = trim( preg_replace( '/\s+/u', ' ', $item ) );
		if ( $item === '' || $item === '-' || $item === '—' || strtolower( $item ) === 'n/a' || strtolower( $item ) === 'tidak ada' || strtolower( $item ) === 'tidak diketahui' ) {
			continue;
		}
		$key = mb_strtolower( $item );
		if ( ! isset( $seen[ $key ] ) ) {
			$seen[ $key ] = true;
			$out[]        = $item;
		}
	}
	return $out;
}

function idn_qp_assign_taxonomy_terms( $post_id, $taxonomy, $names ) {
	if ( ! taxonomy_exists( $taxonomy ) ) {
		return;
	}
	if ( empty( $names ) ) {
		return;
	}

	$term_ids = array();
	foreach ( $names as $name ) {
		$name = trim( (string) $name );
		if ( $name === '' ) {
			continue;
		}
		$existing = term_exists( $name, $taxonomy );
		if ( $existing ) {
			$term_ids[] = is_array( $existing ) ? (int) $existing['term_id'] : (int) $existing;
		} else {
			$created = wp_insert_term( $name, $taxonomy );
			if ( ! is_wp_error( $created ) && ! empty( $created['term_id'] ) ) {
				$term_ids[] = (int) $created['term_id'];
			}
		}
	}

	if ( ! empty( $term_ids ) ) {
		wp_set_object_terms( $post_id, $term_ids, $taxonomy, false );
	}
}

function idn_qp_sideload_cover_from_url( $url, $post_id, $title = '' ) {
	$url = esc_url_raw( trim( (string) $url ) );
	if ( $url === '' ) {
		return 0;
	}

	if ( ! function_exists( 'media_sideload_image' ) ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}

	$att_id = media_sideload_image( $url, $post_id, $title, 'id' );
	if ( is_wp_error( $att_id ) ) {
		return 0;
	}
	return absint( $att_id );
}

function idn_qp_markdown_inline( $text ) {
	// Pertahankan HTML yang sudah ada jika terdeteksi, namun ubah penekanan Markdown umum
	$text = preg_replace( '/\*\*\*(.+?)\*\*\*/us', '<strong><em>$1</em></strong>', $text );
	$text = preg_replace( '/\*\*(.+?)\*\*/us', '<strong>$1</strong>', $text );
	$text = preg_replace( '/(?<!\*)\*(?!\s)(.+?)(?<!\s)\*(?!\*)/us', '<em>$1</em>', $text );
	$text = preg_replace( '/~~(.+?)~~/us', '<del>$1</del>', $text );
	return $text;
}

function idn_qp_format_chapter_html( $raw_text, $convert_markdown = true, $single_line_para = true ) {
	$text = str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $raw_text ) );
	if ( $text === '' ) {
		return '';
	}

	// Jika input sudah berupa HTML berstruktur <p> lengkap dan konversi markdown dimatikan
	if ( ! $convert_markdown && preg_match( '/<\s*p\b/i', $text ) ) {
		return wp_kses_post( $text );
	}

	// Jika sudah mengandung tag <p> tetapi konversi markdown aktif, cukup proses inline markdown
	if ( preg_match( '/<\s*p\b/i', $text ) ) {
		return wp_kses_post( $convert_markdown ? idn_qp_markdown_inline( $text ) : $text );
	}

	$lines  = explode( "\n", $text );
	$blocks = array();
	$buffer = array();

	$flush_buffer = function () use ( &$blocks, &$buffer, $convert_markdown ) {
		if ( empty( $buffer ) ) {
			return;
		}
		$joined = implode( ' ', $buffer );
		$joined = preg_replace( '/[ \t]+/u', ' ', trim( $joined ) );
		if ( $joined !== '' ) {
			$safe = esc_html( $joined );
			if ( $convert_markdown ) {
				$safe = idn_qp_markdown_inline( $safe );
			}
			$blocks[] = '<p>' . $safe . '</p>';
		}
		$buffer = array();
	};

	foreach ( $lines as $line ) {
		$trimmed = trim( $line );

		if ( $trimmed === '' ) {
			$flush_buffer();
			continue;
		}

		// Garis pemisah adegan: ---, ***, ___
		if ( $convert_markdown && preg_match( '/^(\*{3,}|-{3,}|_{3,})$/', $trimmed ) ) {
			$flush_buffer();
			$blocks[] = '<hr />';
			continue;
		}

		// Blockquote Markdown (> ...)
		if ( $convert_markdown && preg_match( '/^>\s*(.+)$/u', $trimmed, $m ) ) {
			$flush_buffer();
			$bq = idn_qp_markdown_inline( esc_html( trim( $m[1] ) ) );
			$blocks[] = '<blockquote><p>' . $bq . '</p></blockquote>';
			continue;
		}

		// Heading Markdown (## / ###)
		if ( $convert_markdown && preg_match( '/^(#{2,4})\s+(.+)$/u', $trimmed, $m ) ) {
			$flush_buffer();
			$lvl = min( 4, max( 2, strlen( $m[1] ) ) );
			$hd  = idn_qp_markdown_inline( esc_html( trim( $m[2] ) ) );
			$blocks[] = '<h' . $lvl . '>' . $hd . '</h' . $lvl . '>';
			continue;
		}

		if ( $single_line_para ) {
			$flush_buffer();
			$safe = esc_html( $trimmed );
			if ( $convert_markdown ) {
				$safe = idn_qp_markdown_inline( $safe );
			}
			$blocks[] = '<p>' . $safe . '</p>';
		} else {
			$buffer[] = $trimmed;
		}
	}

	$flush_buffer();
	return wp_kses_post( implode( "\n\n", $blocks ) );
}

function idn_qp_purge_caches( $post_id = 0 ) {
	if ( $post_id > 0 ) {
		clean_post_cache( $post_id );
		delete_transient( 'manga_chapters_' . $post_id );
		do_action( 'litespeed_purge_post', $post_id );
	}
	do_action( 'litespeed_purge_url', home_url( '/' ) );
	if ( function_exists( 'get_post_type_archive_link' ) ) {
		$arch = get_post_type_archive_link( 'wp-manga' );
		if ( $arch ) {
			do_action( 'litespeed_purge_url', $arch );
		}
	}
}

function idn_qp_get_table_columns( $table_name ) {
	global $wpdb;
	static $cache = array();
	if ( isset( $cache[ $table_name ] ) ) {
		return $cache[ $table_name ];
	}
	$cols = $wpdb->get_col( "SHOW COLUMNS FROM `{$table_name}`", 0 );
	$cache[ $table_name ] = is_array( $cols ) ? $cols : array();
	return $cache[ $table_name ];
}

function idn_qp_suggest_next_chapter( $chapters ) {
	if ( empty( $chapters ) ) {
		return 'Chapter 1';
	}

	// Urutkan natural agar Chapter 26 berada di atas Chapter 9
	usort(
		$chapters,
		function ( $a, $b ) {
			$cmp = strnatcasecmp( (string) $b->chapter_name, (string) $a->chapter_name );
			if ( $cmp !== 0 ) {
				return $cmp;
			}
			return (int) $b->chapter_id <=> (int) $a->chapter_id;
		}
	);

	$latest = trim( (string) $chapters[0]->chapter_name );
	if ( preg_match( '/^(.*?)(\d+(?:\.\d+)?)(.*)$/u', $latest, $m ) ) {
		$prefix = $m[1];
		$num    = $m[2];
		$suffix = $m[3];
		$next   = (int) floor( (float) $num ) + 1;
		return trim( $prefix . $next . $suffix );
	}

	return 'Chapter ' . ( count( $chapters ) + 1 );
}

function idn_qp_insert_single_chapter( $args ) {
	global $wpdb;

	$post_id      = absint( $args['post_id'] ?? 0 );
	$volume_id    = absint( $args['volume_id'] ?? 0 );
	$chapter_name = sanitize_text_field( (string) ( $args['chapter_name'] ?? '' ) );
	$chapter_ext  = sanitize_text_field( (string) ( $args['chapter_name_extend'] ?? '' ) );
	$custom_slug  = sanitize_title( (string) ( $args['chapter_slug'] ?? '' ) );
	$raw_content  = (string) ( $args['chapter_content'] ?? '' );
	$convert_md   = ! empty( $args['convert_markdown'] );
	$single_para  = ! empty( $args['single_line_para'] );
	$dup_mode     = sanitize_key( (string) ( $args['dup_mode'] ?? 'skip' ) );
	$custom_date  = sanitize_text_field( (string) ( $args['chapter_date'] ?? '' ) );

	if ( ! $post_id || get_post_type( $post_id ) !== 'wp-manga' ) {
		return new WP_Error( 'invalid_novel', 'Novel target tidak ditemukan.' );
	}
	if ( $chapter_name === '' ) {
		return new WP_Error( 'empty_name', 'Nama chapter tidak boleh kosong.' );
	}

	$html_content = idn_qp_format_chapter_html( $raw_content, $convert_md, $single_para );
	if ( $html_content === '' ) {
		return new WP_Error( 'empty_content', 'Isi teks chapter kosong.' );
	}

	$ch_table = $wpdb->prefix . 'manga_chapters';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) !== $ch_table ) {
		return new WP_Error( 'missing_table', 'Tabel manga_chapters milik Madara Core tidak ditemukan.' );
	}

	$columns = idn_qp_get_table_columns( $ch_table );
	$slug    = $custom_slug !== '' ? $custom_slug : sanitize_title( $chapter_name );
	if ( $slug === '' ) {
		$slug = 'chapter-' . time();
	}

	// Cek duplikat berdasarkan slug atau nama persis pada novel yang sama
	$existing = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT chapter_id, chapter_slug, chapter_name FROM `{$ch_table}` WHERE post_id = %d AND (chapter_slug = %s OR LOWER(chapter_name) = LOWER(%s)) LIMIT 1",
			$post_id,
			$slug,
			$chapter_name
		)
	);

	$now_mysql = current_time( 'mysql' );
	$now_gmt   = current_time( 'mysql', true );

	if ( $custom_date !== '' ) {
		$ts = strtotime( $custom_date );
		if ( $ts ) {
			$now_mysql = date( 'Y-m-d H:i:s', $ts );
			$now_gmt   = get_gmt_from_date( $now_mysql );
		}
	}

	$action_done = 'created';
	$chapter_id  = 0;

	if ( $existing ) {
		if ( $dup_mode === 'skip' ) {
			return array(
				'status'       => 'skipped',
				'chapter_id'   => (int) $existing->chapter_id,
				'chapter_name' => $chapter_name,
				'chapter_slug' => (string) $existing->chapter_slug,
				'message'      => 'Dilewati (sudah ada).',
				'url'          => trailingslashit( get_permalink( $post_id ) ) . $existing->chapter_slug . '/',
			);
		} elseif ( $dup_mode === 'overwrite' ) {
			$chapter_id  = (int) $existing->chapter_id;
			$slug        = (string) $existing->chapter_slug;
			$action_done = 'updated';

			$update_data = array(
				'chapter_name'        => $chapter_name,
				'chapter_name_extend' => $chapter_ext,
				'volume_id'           => $volume_id,
				'date'                => $now_mysql,
				'date_gmt'            => $now_gmt,
			);
			$wpdb->update( $ch_table, $update_data, array( 'chapter_id' => $chapter_id ) );

			$content_posts = get_posts(
				array(
					'post_type'      => 'chapter_text_content',
					'post_parent'    => $chapter_id,
					'post_status'    => 'any',
					'posts_per_page' => 1,
				)
			);

			if ( ! empty( $content_posts ) ) {
				wp_update_post(
					array(
						'ID'           => $content_posts[0]->ID,
						'post_content' => $html_content,
						'post_status'  => 'publish',
					)
				);
			} else {
				wp_insert_post(
					array(
						'post_type'    => 'chapter_text_content',
						'post_parent'  => $chapter_id,
						'post_title'   => $chapter_id . '-' . $slug,
						'post_name'    => sanitize_title( $chapter_id . '-' . $slug ),
						'post_content' => $html_content,
						'post_status'  => 'publish',
						'post_author'  => get_current_user_id(),
					)
				);
			}
		} else {
			// Mode slug unik
			$base_slug = $slug;
			$counter   = 2;
			while ( $wpdb->get_var( $wpdb->prepare( "SELECT chapter_id FROM `{$ch_table}` WHERE post_id = %d AND chapter_slug = %s LIMIT 1", $post_id, $slug ) ) ) {
				$slug = $base_slug . '-' . $counter;
				$counter++;
			}
		}
	}

	if ( $action_done === 'created' ) {
		$insert_data = array(
			'post_id'             => $post_id,
			'volume_id'           => $volume_id,
			'chapter_name'        => $chapter_name,
			'chapter_name_extend' => $chapter_ext,
			'chapter_slug'        => $slug,
			'date'                => $now_mysql,
			'date_gmt'            => $now_gmt,
		);

		if ( in_array( 'storage_in_use', $columns, true ) ) {
			$insert_data['storage_in_use'] = '';
		}
		if ( in_array( 'chapter_status', $columns, true ) ) {
			$insert_data['chapter_status'] = 1;
		}
		if ( in_array( 'chapter_index', $columns, true ) ) {
			$max_idx = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(chapter_index) FROM `{$ch_table}` WHERE post_id = %d", $post_id ) );
			$insert_data['chapter_index'] = $max_idx + 1;
		}
		if ( in_array( 'chapter_seo', $columns, true ) ) {
			$insert_data['chapter_seo'] = '';
		}
		if ( in_array( 'chapter_warning', $columns, true ) ) {
			$insert_data['chapter_warning'] = '';
		}

		// Filter hanya kolom yang benar-benar ada di tabel DB saat ini
		$safe_insert = array();
		foreach ( $insert_data as $col => $val ) {
			if ( in_array( $col, $columns, true ) ) {
				$safe_insert[ $col ] = $val;
			}
		}

		$inserted = $wpdb->insert( $ch_table, $safe_insert );
		if ( ! $inserted ) {
			return new WP_Error( 'db_insert_failed', 'Gagal menyimpan baris chapter ke database: ' . $wpdb->last_error );
		}

		$chapter_id = (int) $wpdb->insert_id;

		$content_id = wp_insert_post(
			array(
				'post_type'    => 'chapter_text_content',
				'post_parent'  => $chapter_id,
				'post_title'   => $chapter_id . '-' . $slug,
				'post_name'    => sanitize_title( $chapter_id . '-' . $slug ),
				'post_content' => $html_content,
				'post_status'  => 'publish',
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $content_id ) ) {
			return $content_id;
		}
	}

	// Sinkronkan metadata novel agar langsung naik ke daftar Rilis Terbaru
	update_post_meta( $post_id, '_wp_manga_chapter_type', 'text' );
	update_post_meta( $post_id, '_latest_update', current_time( 'timestamp' ) );

	$wpdb->update(
		$wpdb->posts,
		array(
			'post_modified'     => $now_mysql,
			'post_modified_gmt' => $now_gmt,
		),
		array( 'ID' => $post_id )
	);

	do_action( 'madara_new_chapter', $post_id, $chapter_id );

	return array(
		'status'       => $action_done,
		'chapter_id'   => $chapter_id,
		'chapter_name' => $chapter_name,
		'chapter_ext'  => $chapter_ext,
		'chapter_slug' => $slug,
		'url'          => trailingslashit( get_permalink( $post_id ) ) . $slug . '/',
		'message'      => $action_done === 'updated' ? 'Berhasil diperbarui.' : 'Berhasil diterbitkan.',
	);
}

/* ==========================================================================
   3. ENDPOINT AJAX (KHUSUS ADMIN)
   ========================================================================== */

// A. Cek duplikat judul novel secara real-time
add_action( 'wp_ajax_idn_qp_check_novel', 'idn_qp_ajax_check_novel' );
function idn_qp_ajax_check_novel() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
	check_ajax_referer( 'idn_qp_nonce', 'nonce' );

	global $wpdb;
	$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
	if ( mb_strlen( $title ) < 2 ) {
		wp_send_json_success( array( 'matches' => array() ) );
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, post_title, post_status FROM {$wpdb->posts}
			 WHERE post_type = 'wp-manga'
			   AND post_status IN ('publish','draft','pending','future')
			   AND post_title LIKE %s
			 ORDER BY ID DESC LIMIT 5",
			'%' . $wpdb->esc_like( $title ) . '%'
		)
	);

	$matches = array();
	foreach ( (array) $rows as $r ) {
		$matches[] = array(
			'id'      => (int) $r->ID,
			'title'   => (string) $r->post_title,
			'status'  => (string) $r->post_status,
			'exact'   => ( mb_strtolower( trim( $r->post_title ) ) === mb_strtolower( trim( $title ) ) ),
			'url'     => get_permalink( $r->ID ),
			'editUrl' => admin_url( 'post.php?action=edit&post=' . (int) $r->ID ),
		);
	}

	wp_send_json_success( array( 'matches' => $matches ) );
}

// B. Buat atau Update Novel + Seluruh Metadata Madara
add_action( 'wp_ajax_idn_qp_save_novel', 'idn_qp_ajax_save_novel' );
function idn_qp_ajax_save_novel() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
	check_ajax_referer( 'idn_qp_nonce', 'nonce' );

	$update_id   = absint( $_POST['update_post_id'] ?? 0 );
	$title       = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
	$alternative = sanitize_text_field( wp_unslash( $_POST['alternative'] ?? '' ) );
	$authors_raw = sanitize_text_field( wp_unslash( $_POST['author'] ?? '' ) );
	$artists_raw = sanitize_text_field( wp_unslash( $_POST['artist'] ?? '' ) );
	$genres_raw  = sanitize_text_field( wp_unslash( $_POST['genres'] ?? '' ) );
	$tags_raw    = sanitize_text_field( wp_unslash( $_POST['tags'] ?? '' ) );
	$type_val    = sanitize_text_field( wp_unslash( $_POST['novel_type'] ?? '' ) );
	$release_raw = sanitize_text_field( wp_unslash( $_POST['release'] ?? '' ) );
	$status_raw  = sanitize_text_field( wp_unslash( $_POST['novel_status'] ?? 'on-going' ) );
	$post_status = sanitize_key( wp_unslash( $_POST['post_status'] ?? 'publish' ) );
	$synopsis    = (string) wp_unslash( $_POST['synopsis'] ?? '' );
	$cover_id    = absint( $_POST['cover_id'] ?? 0 );
	$cover_url   = esc_url_raw( wp_unslash( $_POST['cover_url'] ?? '' ) );

	if ( $title === '' ) {
		wp_send_json_error( array( 'message' => 'Judul Utama wajib diisi.' ), 400 );
	}
	if ( ! in_array( $post_status, array( 'publish', 'draft', 'pending' ), true ) ) {
		$post_status = 'publish';
	}

	// Format sinopsis rapi menjadi paragraf HTML
	$synopsis_clean = wp_kses_post( wpautop( trim( $synopsis ) ) );

	$post_arr = array(
		'post_type'    => 'wp-manga',
		'post_title'   => $title,
		'post_content' => $synopsis_clean,
		'post_status'  => $post_status,
	);

	$is_update = false;
	if ( $update_id > 0 && get_post_type( $update_id ) === 'wp-manga' ) {
		$post_arr['ID'] = $update_id;
		$post_id        = wp_update_post( $post_arr, true );
		$is_update      = true;
	} else {
		$post_arr['post_author'] = get_current_user_id();
		$post_id                 = wp_insert_post( $post_arr, true );
	}

	if ( is_wp_error( $post_id ) || ! $post_id ) {
		$err = is_wp_error( $post_id ) ? $post_id->get_error_message() : 'Gagal menyimpan novel.';
		wp_send_json_error( array( 'message' => $err ), 500 );
	}

	// Meta utama Madara untuk Novel Teks
	update_post_meta( $post_id, '_wp_manga_chapter_type', 'text' );
	update_post_meta( $post_id, '_wp_manga_status', idn_qp_normalize_status( $status_raw ) );

	if ( $alternative !== '' ) {
		update_post_meta( $post_id, '_wp_manga_alternative', $alternative );
	}
	if ( $type_val !== '' ) {
		update_post_meta( $post_id, '_wp_manga_type', $type_val );
	}
	if ( ! $is_update ) {
		update_post_meta( $post_id, '_latest_update', current_time( 'timestamp' ) );
		if ( get_post_meta( $post_id, '_wp_manga_views', true ) === '' ) {
			update_post_meta( $post_id, '_wp_manga_views', 0 );
		}
	}

	// Ekstrak tahun rilis 4 digit jika ada teks tambahan
	$release_terms = array();
	if ( preg_match( '/\b(19|20)\d{2}\b/', $release_raw, $rm ) ) {
		$release_terms[] = $rm[0];
	} elseif ( trim( $release_raw ) !== '' && trim( $release_raw ) !== '-' ) {
		$release_terms[] = trim( $release_raw );
	}

	// Set seluruh Taksonomi Madara
	$authors = idn_qp_split_csv_clean( $authors_raw );
	$artists = idn_qp_split_csv_clean( $artists_raw );
	$genres  = idn_qp_split_csv_clean( $genres_raw );
	$tags    = idn_qp_split_csv_clean( $tags_raw );

	idn_qp_assign_taxonomy_terms( $post_id, 'wp-manga-author', $authors );
	idn_qp_assign_taxonomy_terms( $post_id, 'wp-manga-artist', $artists );
	idn_qp_assign_taxonomy_terms( $post_id, 'wp-manga-genre', $genres );
	idn_qp_assign_taxonomy_terms( $post_id, 'wp-manga-tag', $tags );
	idn_qp_assign_taxonomy_terms( $post_id, 'wp-manga-release', $release_terms );

	// Pasang Cover (prioritas Media Library ID, fallback Sideload URL)
	$cover_note = '';
	if ( $cover_id > 0 ) {
		set_post_thumbnail( $post_id, $cover_id );
		$cover_note = 'Cover dari Media Library terpasang.';
	} elseif ( $cover_url !== '' ) {
		$downloaded_id = idn_qp_sideload_cover_from_url( $cover_url, $post_id, $title );
		if ( $downloaded_id > 0 ) {
			set_post_thumbnail( $post_id, $downloaded_id );
			$cover_note = 'Cover berhasil diunduh dari URL & dipasang.';
		} else {
			$cover_note = 'Novel tersimpan, tetapi gagal mengunduh gambar dari URL (bisa unggah manual lewat Media Library).';
		}
	}

	idn_qp_purge_caches( $post_id );

	wp_send_json_success(
		array(
			'post_id'     => (int) $post_id,
			'title'       => get_the_title( $post_id ),
			'url'         => get_permalink( $post_id ),
			'editUrl'     => admin_url( 'post.php?action=edit&post=' . (int) $post_id ),
			'isUpdate'    => $is_update,
			'coverNote'   => $cover_note,
			'genreCount'  => count( $genres ),
			'tagCount'    => count( $tags ),
			'message'     => $is_update ? 'Metadata novel berhasil diperbarui!' : 'Novel baru berhasil dibuat beserta seluruh metadatanya!',
		)
	);
}

// C. Ambil Info Chapter Terakhir & Volume milik Novel Terpilih
add_action( 'wp_ajax_idn_qp_novel_info', 'idn_qp_ajax_novel_info' );
function idn_qp_ajax_novel_info() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
	check_ajax_referer( 'idn_qp_nonce', 'nonce' );

	global $wpdb;
	$post_id = absint( $_POST['post_id'] ?? 0 );
	if ( ! $post_id || get_post_type( $post_id ) !== 'wp-manga' ) {
		wp_send_json_error( array( 'message' => 'Novel tidak valid.' ), 400 );
	}

	$ch_table  = $wpdb->prefix . 'manga_chapters';
	$vol_table = $wpdb->prefix . 'manga_volumes';
	$chapters  = array();
	$volumes   = array();

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) === $ch_table ) {
		$chapters = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT chapter_id, volume_id, chapter_name, chapter_name_extend, chapter_slug, date
				 FROM `{$ch_table}` WHERE post_id = %d",
				$post_id
			)
		);
	}

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $vol_table ) ) === $vol_table ) {
		$volumes = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT volume_id, volume_name FROM `{$vol_table}` WHERE post_id = %d ORDER BY volume_id ASC",
				$post_id
			)
		);
	}

	$next_suggestion = idn_qp_suggest_next_chapter( $chapters );

	// Ambil 5 chapter terbaru secara natural
	$recent = array();
	if ( ! empty( $chapters ) ) {
		usort(
			$chapters,
			function ( $a, $b ) {
				$cmp = strnatcasecmp( (string) $b->chapter_name, (string) $a->chapter_name );
				if ( $cmp !== 0 ) {
					return $cmp;
				}
				return (int) $b->chapter_id <=> (int) $a->chapter_id;
			}
		);
		$novel_url = trailingslashit( get_permalink( $post_id ) );
		foreach ( array_slice( $chapters, 0, 5 ) as $ch ) {
			$recent[] = array(
				'id'   => (int) $ch->chapter_id,
				'name' => (string) $ch->chapter_name,
				'ext'  => (string) $ch->chapter_name_extend,
				'slug' => (string) $ch->chapter_slug,
				'date' => (string) $ch->date,
				'url'  => $novel_url . $ch->chapter_slug . '/',
			);
		}
	}

	$vol_list = array();
	foreach ( (array) $volumes as $v ) {
		$vol_list[] = array(
			'id'   => (int) $v->volume_id,
			'name' => (string) $v->volume_name,
		);
	}

	wp_send_json_success(
		array(
			'totalChapters' => count( $chapters ),
			'nextSuggest'   => $next_suggestion,
			'recent'        => $recent,
			'volumes'       => $vol_list,
			'novelUrl'      => get_permalink( $post_id ),
			'editUrl'       => admin_url( 'post.php?action=edit&post=' . $post_id ),
		)
	);
}

// D. Buat Volume Baru untuk Novel Terpilih
add_action( 'wp_ajax_idn_qp_create_volume', 'idn_qp_ajax_create_volume' );
function idn_qp_ajax_create_volume() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
	check_ajax_referer( 'idn_qp_nonce', 'nonce' );

	global $wpdb;
	$post_id  = absint( $_POST['post_id'] ?? 0 );
	$vol_name = sanitize_text_field( wp_unslash( $_POST['volume_name'] ?? '' ) );

	if ( ! $post_id || $vol_name === '' ) {
		wp_send_json_error( array( 'message' => 'Pilih novel dan isi nama volume.' ), 400 );
	}

	$vol_table = $wpdb->prefix . 'manga_volumes';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $vol_table ) ) !== $vol_table ) {
		wp_send_json_error( array( 'message' => 'Tabel manga_volumes tidak ditemukan.' ), 500 );
	}

	$cols = idn_qp_get_table_columns( $vol_table );
	$data = array(
		'post_id'     => $post_id,
		'volume_name' => $vol_name,
	);
	if ( in_array( 'date', $cols, true ) ) {
		$data['date'] = current_time( 'mysql' );
	}
	if ( in_array( 'date_gmt', $cols, true ) ) {
		$data['date_gmt'] = current_time( 'mysql', true );
	}
	if ( in_array( 'volume_index', $cols, true ) ) {
		$max_v = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(volume_index) FROM `{$vol_table}` WHERE post_id = %d", $post_id ) );
		$data['volume_index'] = $max_v + 1;
	}

	$ok = $wpdb->insert( $vol_table, $data );
	if ( ! $ok ) {
		wp_send_json_error( array( 'message' => 'Gagal membuat volume: ' . $wpdb->last_error ), 500 );
	}

	wp_send_json_success(
		array(
			'id'   => (int) $wpdb->insert_id,
			'name' => $vol_name,
		)
	);
}

// E. Terbitkan Single Chapter atau 1 Item dalam Batch
add_action( 'wp_ajax_idn_qp_publish_chapter', 'idn_qp_ajax_publish_chapter' );
function idn_qp_ajax_publish_chapter() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
	check_ajax_referer( 'idn_qp_nonce', 'nonce' );

	$post_id     = absint( $_POST['post_id'] ?? 0 );
	$purge_cache = ! empty( $_POST['purge_cache'] );

	$result = idn_qp_insert_single_chapter(
		array(
			'post_id'             => $post_id,
			'volume_id'           => absint( $_POST['volume_id'] ?? 0 ),
			'chapter_name'        => wp_unslash( $_POST['chapter_name'] ?? '' ),
			'chapter_name_extend' => wp_unslash( $_POST['chapter_name_extend'] ?? '' ),
			'chapter_slug'        => wp_unslash( $_POST['chapter_slug'] ?? '' ),
			'chapter_content'     => wp_unslash( $_POST['chapter_content'] ?? '' ),
			'convert_markdown'    => ! empty( $_POST['convert_markdown'] ),
			'single_line_para'    => ! empty( $_POST['single_line_para'] ),
			'dup_mode'            => wp_unslash( $_POST['dup_mode'] ?? 'skip' ),
			'chapter_date'        => wp_unslash( $_POST['chapter_date'] ?? '' ),
		)
	);

	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}

	if ( $purge_cache ) {
		idn_qp_purge_caches( $post_id );
	}

	wp_send_json_success( $result );
}

// F. Bersihkan Cache Setelah Batch Selesai
add_action( 'wp_ajax_idn_qp_purge_cache', 'idn_qp_ajax_purge_cache' );
function idn_qp_ajax_purge_cache() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
	check_ajax_referer( 'idn_qp_nonce', 'nonce' );
	$post_id = absint( $_POST['post_id'] ?? 0 );
	idn_qp_purge_caches( $post_id );
	wp_send_json_success( array( 'purged' => true ) );
}

/* ==========================================================================
   4. RENDER HALAMAN DASHBOARD QUICK PUBLISH PRO
   ========================================================================== */
function idn_qp_render_admin_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Anda tidak memiliki izin mengakses halaman ini.' );
	}

	$novels = idn_qp_get_novels_list();
	?>
	<div class="wrap idn-qp-wrap">
		<div class="idn-qp-header">
			<div>
				<h1>⚡ Quick Publish Pro — Idnoveland</h1>
				<p>Generate judul novel langsung dari teks <strong>Skill Gemini Metadata-Novel</strong> &amp; terbitkan chapter satuan maupun borongan dalam hitungan detik.</p>
			</div>
			<div class="idn-qp-header-stats">
				<span class="idn-qp-pill">📚 <?php echo intval( count( $novels ) ); ?> Novel di Katalog</span>
				<span class="idn-qp-pill idn-qp-pill--ok">⚡ Mode Teks Madara Aktif</span>
			</div>
		</div>

		<nav class="idn-qp-tabs" role="tablist">
			<button type="button" class="idn-qp-tab is-active" data-qp-tab="novel">📚 Buat / Update Novel (Paste Gemini)</button>
			<button type="button" class="idn-qp-tab" data-qp-tab="chapter">⚡ Update Chapter Cepat (Single &amp; Bulk)</button>
			<button type="button" class="idn-qp-tab" data-qp-tab="history">📋 Riwayat Terbit Sesi (<span id="idn-qp-hist-count">0</span>)</button>
		</nav>

		<!-- ==================== TAB 1: BUAT / UPDATE NOVEL ==================== -->
		<section class="idn-qp-panel is-active" data-qp-panel="novel">
			<div class="idn-qp-grid-2">
				<!-- Kolom Kiri: Kotak Paste Metadata Gemini -->
				<div class="idn-qp-card">
					<div class="idn-qp-card__head">
						<h2>1. Tempel Teks dari Skill Gemini <code>madara-novel-metadata</code></h2>
						<div class="idn-qp-head-actions">
							<button type="button" class="button" id="idn-qp-sample-meta">Isi Contoh</button>
							<button type="button" class="button" id="idn-qp-clear-meta">Bersihkan</button>
						</div>
					</div>
					<p class="idn-qp-hint">Langsung tempel (<code>Ctrl + V</code>) seluruh output dari Gemini — sistem otomatis mengekstrak Judul, Alternatif, Author, Artist, Genre, Tag, Tipe, Tahun Rilis, Status, dan Sinopsis.</p>
					<textarea id="idn-qp-raw-meta" class="idn-qp-textarea" rows="16" placeholder="- **Judul Utama**: ...
- **Judul Alternatif**: ...
- **Pengarang (Author)**: ...
- **Ilustrator (Artist)**: -
- **Genre**: Action, Fantasy, Adventure
- **Tag**: Academy, Sword and Magic, ...
- **Tipe (Type)**: Korean Novel
- **Tahun Rilis (Release)**: 2024
- **Status Novel**: Ongoing
- **Sinopsis**: ..."></textarea>

					<div class="idn-qp-bar-actions">
						<button type="button" class="button button-primary button-hero" id="idn-qp-parse-btn">🔍 Parse Metadata ke Formulir →</button>
						<span id="idn-qp-parse-status" class="idn-qp-inline-status"></span>
					</div>

					<div class="idn-qp-cover-box">
						<h3>🖼️ Sampul Novel (Cover 3:4)</h3>
						<div class="idn-qp-cover-flex">
							<div class="idn-qp-cover-preview" id="idn-qp-cover-preview">
								<span>Belum ada cover</span>
							</div>
							<div class="idn-qp-cover-controls">
								<input type="hidden" id="idn-qp-cover-id" value="0">
								<div class="idn-qp-btn-row">
									<button type="button" class="button button-secondary" id="idn-qp-pick-media">📁 Pilih / Unggah dari Media Library</button>
									<button type="button" class="button" id="idn-qp-clear-cover" style="display:none;">Hapus Cover</button>
								</div>
								<label for="idn-qp-cover-url" class="idn-qp-sublabel">Atau tempel tautan langsung gambar cover (otomatis diunduh ke server):</label>
								<input type="url" id="idn-qp-cover-url" class="regular-text idn-qp-full" placeholder="https://.../cover.jpg">
							</div>
						</div>
					</div>
				</div>

				<!-- Kolom Kanan: Formulir Pratinjau & Generate -->
				<div class="idn-qp-card">
					<div class="idn-qp-card__head">
						<h2>2. Pratinjau &amp; Generate Judul Novel</h2>
						<span id="idn-qp-mode-badge" class="idn-qp-badge-new">Mode: Novel Baru</span>
					</div>

					<input type="hidden" id="idn-qp-update-id" value="0">
					<div id="idn-qp-dup-alert" class="idn-qp-alert" style="display:none;"></div>

					<form id="idn-qp-novel-form" class="idn-qp-form">
						<div class="idn-qp-field">
							<label for="idn-qp-title">Judul Utama <span class="req">*</span></label>
							<input type="text" id="idn-qp-title" required placeholder="Judul utama novel">
						</div>

						<div class="idn-qp-field">
							<label for="idn-qp-alt">Judul Alternatif</label>
							<input type="text" id="idn-qp-alt" placeholder="Judul asli / Romaji / Pinyin / variasi Inggris">
						</div>

						<div class="idn-qp-row-2">
							<div class="idn-qp-field">
								<label for="idn-qp-author">Pengarang (Author)</label>
								<input type="text" id="idn-qp-author" placeholder="Nama pengarang">
							</div>
							<div class="idn-qp-field">
								<label for="idn-qp-artist">Ilustrator (Artist)</label>
								<input type="text" id="idn-qp-artist" placeholder="Kosongkan jika tidak ada">
							</div>
						</div>

						<div class="idn-qp-row-3">
							<div class="idn-qp-field">
								<label for="idn-qp-type">Tipe (Type)</label>
								<input type="text" id="idn-qp-type" list="idn-qp-type-list" placeholder="Web Novel / Korean Novel">
								<datalist id="idn-qp-type-list">
									<option value="Web Novel">
									<option value="Light Novel">
									<option value="Japanese Novel">
									<option value="Korean Novel">
									<option value="Chinese Novel">
								</datalist>
							</div>
							<div class="idn-qp-field">
								<label for="idn-qp-release">Tahun Rilis</label>
								<input type="text" id="idn-qp-release" placeholder="2024">
							</div>
							<div class="idn-qp-field">
								<label for="idn-qp-novel-status">Status Novel</label>
								<select id="idn-qp-novel-status">
									<option value="on-going">Ongoing</option>
									<option value="end">Completed (Tamat)</option>
									<option value="on-hold">Hiatus (On-Hold)</option>
									<option value="canceled">Canceled</option>
								</select>
							</div>
						</div>

						<div class="idn-qp-field">
							<label for="idn-qp-genres">Genre <small>(pisahkan dengan koma)</small></label>
							<input type="text" id="idn-qp-genres" placeholder="Action, Adventure, Fantasy">
							<div class="idn-qp-chips" id="idn-qp-genre-chips"></div>
						</div>

						<div class="idn-qp-field">
							<label for="idn-qp-tags">Tag <small>(murni daftar tag dipisahkan koma)</small></label>
							<textarea id="idn-qp-tags" rows="2" placeholder="Academy, Sword and Magic, Level System"></textarea>
							<div class="idn-qp-chips idn-qp-chips--tag" id="idn-qp-tag-chips"></div>
						</div>

						<div class="idn-qp-field">
							<label for="idn-qp-synopsis">Sinopsis (Bahasa Indonesia)</label>
							<textarea id="idn-qp-synopsis" rows="6" placeholder="Sinopsis novel..."></textarea>
						</div>

						<div class="idn-qp-submit-bar">
							<div class="idn-qp-post-status">
								<label for="idn-qp-post-status">Status Post:</label>
								<select id="idn-qp-post-status">
									<option value="publish">Terbitkan Langsung (Publish)</option>
									<option value="draft">Simpan sebagai Draft</option>
								</select>
							</div>
							<button type="submit" class="button button-primary button-hero" id="idn-qp-generate-btn">🚀 Generate Judul Novel</button>
						</div>
					</form>

					<div id="idn-qp-novel-result" class="idn-qp-result-box" style="display:none;"></div>
				</div>
			</div>
		</section>

		<!-- ==================== TAB 2: UPDATE CHAPTER CEPAT ==================== -->
		<section class="idn-qp-panel" data-qp-panel="chapter">
			<div class="idn-qp-card idn-qp-novel-picker-card">
				<div class="idn-qp-picker-grid">
					<div>
						<label for="idn-qp-novel-search" class="idn-qp-bold-label">📚 Pilih Novel Target</label>
						<input type="search" id="idn-qp-novel-search" class="idn-qp-full" placeholder="Ketik kata kunci untuk menyaring judul novel...">
						<select id="idn-qp-novel-select" class="idn-qp-full" size="1" style="margin-top:6px;">
							<option value="0">— Pilih Novel —</option>
							<?php foreach ( $novels as $nv ) : ?>
								<option value="<?php echo intval( $nv['id'] ); ?>" data-title="<?php echo esc_attr( mb_strtolower( $nv['title'] ) ); ?>">
									<?php echo esc_html( $nv['title'] ); ?><?php echo $nv['status'] !== 'publish' ? ' [' . esc_html( strtoupper( $nv['status'] ) ) . ']' : ''; ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div id="idn-qp-novel-meta-bar" class="idn-qp-novel-meta-bar">
						<span class="idn-qp-muted">Pilih novel di sebelah kiri untuk melihat 5 chapter terakhir &amp; saran nomor chapter berikutnya secara otomatis.</span>
					</div>
				</div>

				<div class="idn-qp-vol-row" id="idn-qp-vol-row" style="display:none;">
					<label for="idn-qp-volume-select"><strong>Volume (Opsional):</strong></label>
					<select id="idn-qp-volume-select">
						<option value="0">Tanpa Volume</option>
					</select>
					<input type="text" id="idn-qp-new-vol-name" placeholder="Nama volume baru (mis. Volume 1)">
					<button type="button" class="button" id="idn-qp-add-vol-btn">+ Tambah Volume</button>
				</div>
			</div>

			<div class="idn-qp-subtabs">
				<button type="button" class="idn-qp-subtab is-active" data-ch-mode="single">✍️ Mode Satuan (Cepat + Auto-Lanjut)</button>
				<button type="button" class="idn-qp-subtab" data-ch-mode="bulk">📦 Mode Borongan / Multi-Chapter (Batch AJAX)</button>
			</div>

			<!-- MODE SATUAN -->
			<div class="idn-qp-card" id="idn-qp-mode-single">
				<form id="idn-qp-single-ch-form">
					<div class="idn-qp-row-3">
						<div class="idn-qp-field">
							<label for="idn-qp-ch-name">Nama Chapter <span class="req">*</span></label>
							<input type="text" id="idn-qp-ch-name" required placeholder="Chapter 1">
						</div>
						<div class="idn-qp-field">
							<label for="idn-qp-ch-ext">Judul Tambahan / Sub-judul <small>(opsional)</small></label>
							<input type="text" id="idn-qp-ch-ext" placeholder="Mis. Awal Mula Petualangan">
						</div>
						<div class="idn-qp-field">
							<label for="idn-qp-ch-slug">Slug URL <small>(otomatis jika kosong)</small></label>
							<input type="text" id="idn-qp-ch-slug" placeholder="chapter-1">
						</div>
					</div>

					<div class="idn-qp-toolbar-row">
						<div class="idn-qp-toggles">
							<label><input type="checkbox" id="idn-qp-md-on" checked> Auto-Konversi Markdown (<code>**tebal**</code>, <code>*miring*</code>, <code>---</code>)</label>
							<label><input type="checkbox" id="idn-qp-single-line" checked> Setiap baris baru = paragraf</label>
							<label>Jika duplikat:
								<select id="idn-qp-dup-mode">
									<option value="skip">Lewati</option>
									<option value="overwrite">Timpa Isi Lama</option>
									<option value="unique">Buat Slug Unik</option>
								</select>
							</label>
						</div>
						<div class="idn-qp-editor-btns">
							<button type="button" class="button" id="idn-qp-clean-text">🧹 Rapikan Spasi</button>
							<button type="button" class="button" id="idn-qp-preview-toggle">👁️ Pratinjau Baca</button>
						</div>
					</div>

					<div class="idn-qp-field">
						<div class="idn-qp-editor-head">
							<label for="idn-qp-ch-content">Isi Teks Chapter <span class="req">*</span></label>
							<span id="idn-qp-word-stats" class="idn-qp-word-stats">0 kata • 0 paragraf • ± 0 menit baca</span>
						</div>
						<textarea id="idn-qp-ch-content" class="idn-qp-textarea idn-qp-textarea--reader" rows="16" placeholder="Tempel teks hasil terjemahan chapter di sini... (Tekan Ctrl + Enter untuk langsung terbitkan)"></textarea>
						<div id="idn-qp-ch-preview" class="idn-qp-reader-preview" style="display:none;"></div>
					</div>

					<div class="idn-qp-submit-bar">
						<label class="idn-qp-next-opt">
							<input type="checkbox" id="idn-qp-auto-next" checked>
							Kosongkan teks &amp; naikkan nomor chapter otomatis setelah terbit
						</label>
						<div class="idn-qp-btn-row">
							<button type="submit" class="button button-primary button-hero" id="idn-qp-pub-single-btn">⚡ Terbitkan Chapter (Ctrl + Enter)</button>
						</div>
					</div>
				</form>
				<div id="idn-qp-single-result" class="idn-qp-result-box" style="display:none;"></div>
			</div>

			<!-- MODE BORONGAN / BULK -->
			<div class="idn-qp-card" id="idn-qp-mode-bulk" style="display:none;">
				<p class="idn-qp-hint">
					Tempel banyak chapter sekaligus. Sistem mendukung pemisah manual <code>===CHAPTER===</code> atau <strong>deteksi otomatis</strong> baris judul bab (seperti <code>Chapter 27</code>, <code>Chapter 27: Judul Bab</code>, <code># Chapter 27</code>, atau <code>Bab 27 - Judul</code>).
				</p>

			<div class="idn-qp-toolbar-row">
						<div class="idn-qp-toggles">
							<label><input type="checkbox" id="idn-qp-auto-parse-title" checked> Auto-deteksi Nomor &amp; Sub-judul</label>
							<label><input type="checkbox" id="idn-qp-strip-title-line" checked> Hapus baris judul dari isi</label>
							<label><input type="checkbox" id="idn-qp-md-on" checked> Auto-Markdown</label>
							<label><input type="checkbox" id="idn-qp-single-line" checked> 1 baris = paragraf</label>
							<label>Duplikat:
								<select id="idn-qp-dup-mode">
									<option value="skip">Lewati</option>
									<option value="overwrite">Timpa Isi Lama</option>
									<option value="unique">Buat Slug Unik</option>
								</select>
							</label>
						</div>
						<div class="idn-qp-editor-btns">
							<button type="button" class="button" id="idn-qp-detect-title-btn">✨ Deteksi Judul</button>
							<button type="button" class="button" id="idn-qp-clean-text">🧹 Rapikan Spasi</button>
							<button type="button" class="button" id="idn-qp-preview-toggle">👁️ Pratinjau Baca</button>
						</div>
					</div>
					<div id="idn-qp-autodetect-bar" class="idn-qp-detect-bar" style="display:none;"></div>

				<textarea id="idn-qp-bulk-raw" class="idn-qp-textarea" rows="14" placeholder="Chapter 27: Pertemuan di Akademi
Paragraf pertama chapter 27...

Paragraf kedua chapter 27...

===CHAPTER===
Chapter 28: Ujian Pertama
Paragraf pertama chapter 28..."></textarea>

				<div class="idn-qp-bar-actions">
					<button type="button" class="button button-primary button-hero" id="idn-qp-bulk-parse-btn">🔎 Pecah &amp; Pratinjau Daftar Chapter</button>
					<span id="idn-qp-bulk-summary" class="idn-qp-inline-status"></span>
				</div>

				<div id="idn-qp-bulk-list-wrap" style="display:none; margin-top:16px;">
					<div class="idn-qp-bulk-progress" id="idn-qp-bulk-progress" style="display:none;">
						<div class="idn-qp-progress-track"><div class="idn-qp-progress-fill" id="idn-qp-progress-fill"></div></div>
						<div class="idn-qp-progress-text" id="idn-qp-progress-text">Memproses 0 / 0...</div>
					</div>

					<table class="widefat striped idn-qp-bulk-table">
						<thead>
							<tr>
								<th style="width:32px;"><input type="checkbox" id="idn-qp-bulk-check-all" checked></th>
								<th style="width:22%;">Nama Chapter</th>
								<th style="width:28%;">Sub-judul (Opsional)</th>
								<th style="width:14%;">Statistik</th>
								<th style="width:22%;">Cuplikan Awal</th>
								<th style="width:14%;">Status</th>
							</tr>
						</thead>
						<tbody id="idn-qp-bulk-tbody"></tbody>
					</table>

					<div class="idn-qp-submit-bar" style="margin-top:14px;">
						<span class="idn-qp-muted">Pemrosesan dilakukan satu per satu via AJAX agar aman dari timeout server.</span>
						<button type="button" class="button button-primary button-hero" id="idn-qp-bulk-run-btn">🚀 Terbitkan Semua Chapter Terpilih</button>
					</div>
				</div>
			</div>
		</section>

		<!-- ==================== TAB 3: RIWAYAT SESI ==================== -->
		<section class="idn-qp-panel" data-qp-panel="history">
			<div class="idn-qp-card">
				<div class="idn-qp-card__head">
					<h2>📋 Riwayat Publikasi Sesi Ini</h2>
					<button type="button" class="button" id="idn-qp-clear-hist">Kosongkan Daftar</button>
				</div>
				<div id="idn-qp-history-list" class="idn-qp-history-list">
					<p class="idn-qp-muted">Belum ada novel atau chapter yang diterbitkan pada sesi ini.</p>
				</div>
			</div>
		</section>
	</div>
	<?php
}