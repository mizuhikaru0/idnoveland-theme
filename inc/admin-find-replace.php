<?php
/**
 * Idnoveland: Admin Find & Replace Pro (Khusus Dashboard WP Admin)
 * Mendukung Chapter Bacaan Madara, Judul Chapter, Info Novel, Post/Page, Pengumuman, Request & Komentar
 * File: madara-child/inc/admin-find-replace.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. CPT RIWAYAT UNDO & HELPER STRING AMAN
   ========================================================================== */
add_action( 'init', 'idn_fr_pro_register_history_cpt', 15 );
function idn_fr_pro_register_history_cpt() {
	register_post_type(
		'idn_fr_history',
		array(
			'labels'          => array( 'name' => 'Riwayat Find & Replace' ),
			'public'          => false,
			'show_ui'         => false,
			'capability_type' => 'post',
			'supports'        => array( 'title', 'editor' ),
		)
	);
}

function idn_fr_pro_strlen( $str ) {
	return function_exists( 'mb_strlen' ) ? mb_strlen( $str, 'UTF-8' ) : strlen( $str );
}

function idn_fr_pro_substr( $str, $start, $len = null ) {
	if ( function_exists( 'mb_substr' ) ) {
		return null === $len ? mb_substr( $str, $start, null, 'UTF-8' ) : mb_substr( $str, $start, $len, 'UTF-8' );
	}
	return null === $len ? substr( $str, $start ) : substr( $str, $start, $len );
}

function idn_fr_pro_upper( $str ) {
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $str, 'UTF-8' ) : strtoupper( $str );
}

function idn_fr_pro_lower( $str ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( $str, 'UTF-8' ) : strtolower( $str );
}

function idn_fr_pro_match_case( $matched, $replacement ) {
	if ( $replacement === '' || $matched === '' ) {
		return $replacement;
	}
	$len = idn_fr_pro_strlen( $matched );
	if ( $len > 1 && $matched === idn_fr_pro_upper( $matched ) && $matched !== idn_fr_pro_lower( $matched ) ) {
		return idn_fr_pro_upper( $replacement );
	}
	$first = idn_fr_pro_substr( $matched, 0, 1 );
	if ( $first === idn_fr_pro_upper( $first ) && $first !== idn_fr_pro_lower( $first ) ) {
		return idn_fr_pro_upper( idn_fr_pro_substr( $replacement, 0, 1 ) ) . idn_fr_pro_substr( $replacement, 1 );
	}
	if ( $matched === idn_fr_pro_lower( $matched ) ) {
		return idn_fr_pro_lower( $replacement );
	}
	return $replacement;
}

/* ==========================================================================
   2. MENU KHUSUS ADMIN DI DASHBOARD WP ADMIN & MUAT ASET ADMIN SAJA
   ========================================================================== */
add_action( 'admin_menu', 'idn_fr_pro_admin_menu', 30 );
function idn_fr_pro_admin_menu() {
	add_menu_page(
		'Find & Replace Pro — Idnoveland',
		'Find & Replace Pro',
		'manage_options',
		'idn-find-replace-pro',
		'idn_fr_pro_render_admin_page',
		'dashicons-search',
		58
	);
}

add_action( 'admin_enqueue_scripts', 'idn_fr_pro_enqueue_admin_assets' );
function idn_fr_pro_enqueue_admin_assets( $hook ) {
	if ( $hook !== 'toplevel_page_idn-find-replace-pro' ) {
		return;
	}

	$dir      = get_stylesheet_directory();
	$uri      = get_stylesheet_directory_uri();
	$css_path = $dir . '/assets/css/admin-find-replace.css';
	$js_path  = $dir . '/assets/js/admin-find-replace.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style( 'idn-fr-pro-css', $uri . '/assets/css/admin-find-replace.css', array(), filemtime( $css_path ) );
	}

	if ( file_exists( $js_path ) ) {
		wp_enqueue_script( 'idn-fr-pro-js', $uri . '/assets/js/admin-find-replace.js', array(), filemtime( $js_path ), true );
		wp_localize_script(
			'idn-fr-pro-js',
			'IDN_FR_PRO',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'idn_fr_pro_nonce' ),
				'presets' => get_option( 'idn_fr_pro_presets', array() ),
			)
		);
	}
}

/* ==========================================================================
   3. MESIN REGEX & PENGGANTIAN HTML-SAFE (WHOLE WORD, CASE SENSITIVE, SMART CASE, REGEX)
   ========================================================================== */
function idn_fr_pro_compile_rule( $rule, $opts ) {
	$find = isset( $rule['find'] ) ? (string) $rule['find'] : '';
	if ( $find === '' ) {
		return new WP_Error( 'empty_find', 'Kolom "Cari Teks" tidak boleh kosong.' );
	}

	$use_regex      = ! empty( $opts['use_regex'] );
	$case_sensitive = ! empty( $opts['case_sensitive'] );
	$whole_word     = ! empty( $opts['whole_word'] );

	if ( $use_regex ) {
		$pattern = str_replace( '/', '\/', $find );
		if ( $whole_word ) {
			$pattern = '(?<![\p{L}\p{M}\p{N}_])(?:' . $pattern . ')(?![\p{L}\p{M}\p{N}_])';
		}
	} else {
		$pattern = preg_quote( $find, '/' );
		if ( $whole_word ) {
			$pattern = '(?<![\p{L}\p{M}\p{N}_])' . $pattern . '(?![\p{L}\p{M}\p{N}_])';
		}
	}

	$modifiers = 'u' . ( $case_sensitive ? '' : 'i' );
	$regex     = '/' . $pattern . '/' . $modifiers;

	if ( @preg_match( $regex, '' ) === false ) {
		return new WP_Error( 'bad_regex', 'Pola Regex tidak valid pada: ' . $find );
	}

	return array(
		'find'       => $find,
		'replace'    => isset( $rule['replace'] ) ? (string) $rule['replace'] : '',
		'regex'      => $regex,
		'use_regex'  => $use_regex,
		'smart_case' => ! $case_sensitive && ! $use_regex && ! empty( $opts['smart_case'] ),
	);
}

function idn_fr_pro_apply_rules_to_segment( $segment, $compiled_rules, &$count_out ) {
	$result = $segment;
	foreach ( $compiled_rules as $r ) {
		$c = 0;
		if ( $r['use_regex'] ) {
			$updated = preg_replace( $r['regex'], $r['replace'], $result, -1, $c );
			if ( is_string( $updated ) ) {
				$result = $updated;
			}
		} else {
			$rep        = $r['replace'];
			$smart_case = $r['smart_case'];
			$updated    = preg_replace_callback(
				$r['regex'],
				function ( $m ) use ( $rep, $smart_case, &$c ) {
					$c++;
					return $smart_case ? idn_fr_pro_match_case( $m[0], $rep ) : $rep;
				},
				$result
			);
			if ( is_string( $updated ) ) {
				$result = $updated;
			}
		}
		$count_out += (int) $c;
	}
	return $result;
}

function idn_fr_pro_process_text( $text, $compiled_rules, $html_safe = true ) {
	$count = 0;
	if ( $text === '' || empty( $compiled_rules ) ) {
		return array(
			'text'  => $text,
			'count' => 0,
		);
	}

	if ( ! $html_safe ) {
		$new_text = idn_fr_pro_apply_rules_to_segment( $text, $compiled_rules, $count );
		return array(
			'text'  => $new_text,
			'count' => $count,
		);
	}

	// Pisahkan tag HTML, <script>, dan <style> agar hanya teks biasa yang diproses
	$parts = preg_split( '/(<script\b[^>]*>.*?<\/script>|<style\b[^>]*>.*?<\/style>|<[^>]+>)/is', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		$new_text = idn_fr_pro_apply_rules_to_segment( $text, $compiled_rules, $count );
		return array(
			'text'  => $new_text,
			'count' => $count,
		);
	}

	$len = count( $parts );
	for ( $i = 0; $i < $len; $i += 2 ) {
		if ( $parts[ $i ] !== '' ) {
			$parts[ $i ] = idn_fr_pro_apply_rules_to_segment( $parts[ $i ], $compiled_rules, $count );
		}
	}

	return array(
		'text'  => implode( '', $parts ),
		'count' => $count,
	);
}

function idn_fr_pro_build_snippets( $raw_text, $compiled_rules, $html_safe = true, $max_snippets = 3 ) {
	$plain = $html_safe ? html_entity_decode( wp_strip_all_tags( $raw_text ), ENT_QUOTES, 'UTF-8' ) : $raw_text;
	$plain = preg_replace( '/\s+/u', ' ', trim( (string) $plain ) );
	if ( $plain === '' ) {
		return array();
	}

	$snippets = array();
	foreach ( $compiled_rules as $r ) {
		if ( count( $snippets ) >= $max_snippets ) {
			break;
		}
		if ( preg_match_all( $r['regex'], $plain, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $m ) {
				if ( count( $snippets ) >= $max_snippets ) {
					break;
				}
				$matched_str = $m[0];
				$byte_offset = $m[1];
				$before_raw  = substr( $plain, 0, $byte_offset );
				$after_raw   = substr( $plain, $byte_offset + strlen( $matched_str ) );

				$before_len  = idn_fr_pro_strlen( $before_raw );
				$ctx_before  = $before_len > 55 ? '…' . idn_fr_pro_substr( $before_raw, $before_len - 55 ) : $before_raw;
				$ctx_after   = idn_fr_pro_strlen( $after_raw ) > 55 ? idn_fr_pro_substr( $after_raw, 0, 55 ) . '…' : $after_raw;

				if ( $r['use_regex'] ) {
					$rep_val = preg_replace( $r['regex'], $r['replace'], $matched_str, 1 );
				} else {
					$rep_val = $r['smart_case'] ? idn_fr_pro_match_case( $matched_str, $r['replace'] ) : $r['replace'];
				}

				$snippets[] = esc_html( $ctx_before )
					. '<del class="idn-diff-del">' . esc_html( $matched_str ) . '</del>'
					. '<ins class="idn-diff-ins">' . esc_html( $rep_val === '' ? '(dihapus)' : $rep_val ) . '</ins>'
					. esc_html( $ctx_after );
			}
		}
	}
	return $snippets;
}

/* ==========================================================================
   4. PENGUMPULAN TARGET KONTEN DI SELURUH WEB (CHAPTER MADARA & LUAR CHAPTER)
   ========================================================================== */
function idn_fr_pro_collect_targets( $scopes, $novel_id = 0, $chapter_filter = '' ) {
	global $wpdb;
	$targets   = array();
	$ch_table  = $wpdb->prefix . 'manga_chapters';
	$has_chtbl = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) === $ch_table );
	$chap_map  = array();
	$novel_map = array();

	// Bangun peta novel & chapter Madara jika cakupan menyentuh chapter
	if ( $has_chtbl && ( in_array( 'chapter_content', $scopes, true ) || in_array( 'chapter_titles', $scopes, true ) ) ) {
		if ( $novel_id > 0 ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT chapter_id, post_id, chapter_name, chapter_name_extend, chapter_slug FROM {$ch_table} WHERE post_id = %d ORDER BY chapter_id ASC",
					$novel_id
				)
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT chapter_id, post_id, chapter_name, chapter_name_extend, chapter_slug FROM {$ch_table} ORDER BY post_id ASC, chapter_id ASC"
			);
		}

		$cf_lower = $chapter_filter !== '' ? idn_fr_pro_lower( $chapter_filter ) : '';
		foreach ( (array) $rows as $row ) {
			$full_name = trim( $row->chapter_name . ( $row->chapter_name_extend ? ' — ' . $row->chapter_name_extend : '' ) );
			if ( $cf_lower !== '' && strpos( idn_fr_pro_lower( $full_name ), $cf_lower ) === false ) {
				continue;
			}
			$chap_map[ (int) $row->chapter_id ] = $row;
			if ( ! isset( $novel_map[ (int) $row->post_id ] ) ) {
				$novel_map[ (int) $row->post_id ] = get_the_title( (int) $row->post_id ) ?: 'Novel #' . (int) $row->post_id;
			}
		}
	}

	// A. Isi Teks Chapter Bacaan (wp_posts: post_type = chapter_text_content)
	if ( in_array( 'chapter_content', $scopes, true ) ) {
		$sql   = "SELECT ID, post_parent, post_title, post_content FROM {$wpdb->posts} WHERE post_type = 'chapter_text_content' AND post_status != 'trash'";
		$posts = $wpdb->get_results( $sql );

		foreach ( (array) $posts as $p ) {
			$cid = (int) $p->post_parent;
			// Jika filter novel atau filter nama chapter aktif, pastikan chapter cocok
			if ( ( $novel_id > 0 || $chapter_filter !== '' ) && ! isset( $chap_map[ $cid ] ) ) {
				continue;
			}
			$label = 'Isi Chapter #' . $p->ID;
			$link  = '';
			if ( isset( $chap_map[ $cid ] ) ) {
				$c_row   = $chap_map[ $cid ];
				$n_title = isset( $novel_map[ (int) $c_row->post_id ] ) ? $novel_map[ (int) $c_row->post_id ] : 'Novel #' . $c_row->post_id;
				$label   = $n_title . ' → ' . trim( $c_row->chapter_name . ( $c_row->chapter_name_extend ? ' - ' . $c_row->chapter_name_extend : '' ) );
				$link    = trailingslashit( get_permalink( (int) $c_row->post_id ) ) . $c_row->chapter_slug . '/';
			}
			$targets[] = array(
				'key'        => 'post_content:' . $p->ID,
				'table'      => 'post',
				'id'         => (int) $p->ID,
				'field'      => 'post_content',
				'scope'      => 'chapter_content',
				'scopeLabel' => 'Isi Chapter',
				'label'      => $label,
				'text'       => (string) $p->post_content,
				'htmlSafe'   => true,
				'viewUrl'    => $link,
				'editUrl'    => isset( $chap_map[ $cid ] ) ? get_edit_post_link( (int) $chap_map[ $cid ]->post_id, 'raw' ) : '',
			);
		}
	}

	// B. Judul & Sub-judul Chapter (tabel wp_manga_chapters)
	if ( in_array( 'chapter_titles', $scopes, true ) && ! empty( $chap_map ) ) {
		foreach ( $chap_map as $cid => $c_row ) {
			$n_title = isset( $novel_map[ (int) $c_row->post_id ] ) ? $novel_map[ (int) $c_row->post_id ] : 'Novel #' . $c_row->post_id;
			$link    = trailingslashit( get_permalink( (int) $c_row->post_id ) ) . $c_row->chapter_slug . '/';
			if ( (string) $c_row->chapter_name !== '' ) {
				$targets[] = array(
					'key'        => 'chap_name:' . $cid,
					'table'      => 'manga_chapter',
					'id'         => (int) $cid,
					'field'      => 'chapter_name',
					'scope'      => 'chapter_titles',
					'scopeLabel' => 'Judul Chapter',
					'label'      => $n_title . ' → ' . $c_row->chapter_name,
					'text'       => (string) $c_row->chapter_name,
					'htmlSafe'   => false,
					'viewUrl'    => $link,
					'editUrl'    => get_edit_post_link( (int) $c_row->post_id, 'raw' ),
				);
			}
			if ( (string) $c_row->chapter_name_extend !== '' ) {
				$targets[] = array(
					'key'        => 'chap_ext:' . $cid,
					'table'      => 'manga_chapter',
					'id'         => (int) $cid,
					'field'      => 'chapter_name_extend',
					'scope'      => 'chapter_titles',
					'scopeLabel' => 'Sub-judul Chapter',
					'label'      => $n_title . ' → ' . $c_row->chapter_name . ' (Sub-judul)',
					'text'       => (string) $c_row->chapter_name_extend,
					'htmlSafe'   => false,
					'viewUrl'    => $link,
					'editUrl'    => get_edit_post_link( (int) $c_row->post_id, 'raw' ),
				);
			}
		}
	}

	// C. Info Novel: Judul, Sinopsis & Judul Alternatif (wp-manga)
	if ( in_array( 'novel_info', $scopes, true ) ) {
		$n_args = array(
			'post_type'      => 'wp-manga',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
		);
		if ( $novel_id > 0 ) {
			$n_args['post__in'] = array( $novel_id );
		}
		foreach ( get_posts( $n_args ) as $np ) {
			$url  = get_permalink( $np->ID );
			$edit = get_edit_post_link( $np->ID, 'raw' );
			$targets[] = array(
				'key'        => 'post_title:' . $np->ID,
				'table'      => 'post',
				'id'         => (int) $np->ID,
				'field'      => 'post_title',
				'scope'      => 'novel_info',
				'scopeLabel' => 'Judul Novel',
				'label'      => $np->post_title . ' (Judul)',
				'text'       => (string) $np->post_title,
				'htmlSafe'   => false,
				'viewUrl'    => $url,
				'editUrl'    => $edit,
			);
			$targets[] = array(
				'key'        => 'post_content:' . $np->ID,
				'table'      => 'post',
				'id'         => (int) $np->ID,
				'field'      => 'post_content',
				'scope'      => 'novel_info',
				'scopeLabel' => 'Sinopsis Novel',
				'label'      => $np->post_title . ' (Sinopsis)',
				'text'       => (string) $np->post_content,
				'htmlSafe'   => true,
				'viewUrl'    => $url,
				'editUrl'    => $edit,
			);
			$alt = (string) get_post_meta( $np->ID, '_wp_manga_alternative', true );
			if ( $alt !== '' ) {
				$targets[] = array(
					'key'        => 'post_meta:' . $np->ID . ':_wp_manga_alternative',
					'table'      => 'postmeta',
					'id'         => (int) $np->ID,
					'field'      => '_wp_manga_alternative',
					'scope'      => 'novel_info',
					'scopeLabel' => 'Judul Alternatif',
					'label'      => $np->post_title . ' (Judul Alternatif)',
					'text'       => $alt,
					'htmlSafe'   => false,
					'viewUrl'    => $url,
					'editUrl'    => $edit,
				);
			}
		}
	}

	// D. Postingan & Halaman Web (post & page)
	$ext_post_types = array();
	if ( in_array( 'pages_posts', $scopes, true ) ) {
		$ext_post_types[] = 'post';
		$ext_post_types[] = 'page';
	}
	if ( in_array( 'announcements_requests', $scopes, true ) ) {
		$ext_post_types[] = 'idn_announcement';
		$ext_post_types[] = 'idn_novel_request';
	}

	if ( ! empty( $ext_post_types ) ) {
		$ext_posts = get_posts(
			array(
				'post_type'      => $ext_post_types,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
			)
		);
		$pt_labels = array(
			'post'              => 'Postingan',
			'page'              => 'Halaman',
			'idn_announcement'  => 'Pengumuman',
			'idn_novel_request' => 'Request Novel',
		);
		foreach ( $ext_posts as $ep ) {
			$lbl_type = isset( $pt_labels[ $ep->post_type ] ) ? $pt_labels[ $ep->post_type ] : $ep->post_type;
			$sc_key   = in_array( $ep->post_type, array( 'post', 'page' ), true ) ? 'pages_posts' : 'announcements_requests';
			$edit     = get_edit_post_link( $ep->ID, 'raw' );
			$view     = in_array( $ep->post_type, array( 'post', 'page' ), true ) ? get_permalink( $ep->ID ) : '';

			$targets[] = array(
				'key'        => 'post_title:' . $ep->ID,
				'table'      => 'post',
				'id'         => (int) $ep->ID,
				'field'      => 'post_title',
				'scope'      => $sc_key,
				'scopeLabel' => 'Judul ' . $lbl_type,
				'label'      => $ep->post_title . ' (Judul)',
				'text'       => (string) $ep->post_title,
				'htmlSafe'   => false,
				'viewUrl'    => $view,
				'editUrl'    => $edit,
			);
			$targets[] = array(
				'key'        => 'post_content:' . $ep->ID,
				'table'      => 'post',
				'id'         => (int) $ep->ID,
				'field'      => 'post_content',
				'scope'      => $sc_key,
				'scopeLabel' => 'Isi ' . $lbl_type,
				'label'      => $ep->post_title,
				'text'       => (string) $ep->post_content,
				'htmlSafe'   => true,
				'viewUrl'    => $view,
				'editUrl'    => $edit,
			);
		}
	}

	// E. Komentar Pembaca (wp_comments)
	if ( in_array( 'comments', $scopes, true ) ) {
		$c_args = array(
			'status' => array( 'approve', 'hold' ),
			'number' => 1000,
		);
		if ( $novel_id > 0 ) {
			$c_args['post_id'] = $novel_id;
		}
		foreach ( get_comments( $c_args ) as $cm ) {
			$targets[] = array(
				'key'        => 'comment:' . $cm->comment_ID,
				'table'      => 'comment',
				'id'         => (int) $cm->comment_ID,
				'field'      => 'comment_content',
				'scope'      => 'comments',
				'scopeLabel' => 'Komentar',
				'label'      => 'Komentar #' . $cm->comment_ID . ' oleh ' . ( $cm->comment_author ?: 'Tamu' ) . ' (' . get_the_title( $cm->comment_post_ID ) . ')',
				'text'       => (string) $cm->comment_content,
				'htmlSafe'   => false,
				'viewUrl'    => get_comment_link( $cm ),
				'editUrl'    => admin_url( 'comment.php?action=editcomment&c=' . (int) $cm->comment_ID ),
			);
		}
	}

	return $targets;
}

function idn_fr_pro_write_target_value( $table, $id, $field, $new_value ) {
	global $wpdb;

	if ( $table === 'post' && in_array( $field, array( 'post_title', 'post_content', 'post_excerpt' ), true ) ) {
		$wpdb->update(
			$wpdb->posts,
			array( $field => $new_value ),
			array( 'ID' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
		clean_post_cache( (int) $id );
		return true;
	}

	if ( $table === 'postmeta' && $field === '_wp_manga_alternative' ) {
		update_post_meta( (int) $id, $field, $new_value );
		clean_post_cache( (int) $id );
		return true;
	}

	if ( $table === 'manga_chapter' && in_array( $field, array( 'chapter_name', 'chapter_name_extend' ), true ) ) {
		$wpdb->update(
			$wpdb->prefix . 'manga_chapters',
			array( $field => $new_value ),
			array( 'chapter_id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
		return true;
	}

	if ( $table === 'comment' && $field === 'comment_content' ) {
		$wpdb->update(
			$wpdb->comments,
			array( 'comment_content' => $new_value ),
			array( 'comment_ID' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
		clean_comment_cache( (int) $id );
		return true;
	}

	return false;
}

function idn_fr_pro_read_target_value( $table, $id, $field ) {
	global $wpdb;

	if ( $table === 'post' && in_array( $field, array( 'post_title', 'post_content', 'post_excerpt' ), true ) ) {
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT {$field} FROM {$wpdb->posts} WHERE ID = %d", (int) $id ) );
	}
	if ( $table === 'postmeta' && $field === '_wp_manga_alternative' ) {
		return (string) get_post_meta( (int) $id, $field, true );
	}
	if ( $table === 'manga_chapter' && in_array( $field, array( 'chapter_name', 'chapter_name_extend' ), true ) ) {
		$tbl = $wpdb->prefix . 'manga_chapters';
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT {$field} FROM {$tbl} WHERE chapter_id = %d", (int) $id ) );
	}
	if ( $table === 'comment' && $field === 'comment_content' ) {
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT comment_content FROM {$wpdb->comments} WHERE comment_ID = %d", (int) $id ) );
	}
	return '';
}

/* ==========================================================================
   5. ENDPOINT AJAX: PREVIEW, EKSEKUSI BATCH, UNDO, RIWAYAT & PRESET
   ========================================================================== */
function idn_fr_pro_parse_request_rules_and_opts() {
	$raw_rules = isset( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : '[]';
	$rules_arr = json_decode( $raw_rules, true );
	if ( ! is_array( $rules_arr ) || empty( $rules_arr ) ) {
		wp_send_json_error( array( 'message' => 'Masukkan minimal 1 pasangan kata Cari & Ganti.' ), 400 );
	}

	$opts = array(
		'case_sensitive' => ! empty( $_POST['case_sensitive'] ),
		'whole_word'     => ! empty( $_POST['whole_word'] ),
		'smart_case'     => ! empty( $_POST['smart_case'] ),
		'use_regex'      => ! empty( $_POST['use_regex'] ),
		'html_safe'      => ! empty( $_POST['html_safe'] ),
	);

	$compiled = array();
	foreach ( $rules_arr as $r ) {
		if ( ! isset( $r['find'] ) || (string) $r['find'] === '' ) {
			continue;
		}
		$c = idn_fr_pro_compile_rule( $r, $opts );
		if ( is_wp_error( $c ) ) {
			wp_send_json_error( array( 'message' => $c->get_error_message() ), 400 );
		}
		$compiled[] = $c;
	}

	if ( empty( $compiled ) ) {
		wp_send_json_error( array( 'message' => 'Kolom "Cari Teks" tidak boleh kosong.' ), 400 );
	}

	return array( $compiled, $opts );
}

add_action( 'wp_ajax_idn_fr_pro_preview', 'idn_fr_pro_ajax_preview' );
function idn_fr_pro_ajax_preview() {
	check_ajax_referer( 'idn_fr_pro_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Khusus Administrator.' ), 403 );
	}

	list( $compiled, $opts ) = idn_fr_pro_parse_request_rules_and_opts();

	$raw_scopes     = isset( $_POST['scopes'] ) ? wp_unslash( $_POST['scopes'] ) : '[]';
	$scopes         = json_decode( $raw_scopes, true );
	$novel_id       = isset( $_POST['novel_id'] ) ? absint( $_POST['novel_id'] ) : 0;
	$chapter_filter = isset( $_POST['chapter_filter'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['chapter_filter'] ) ) ) : '';

	if ( ! is_array( $scopes ) || empty( $scopes ) ) {
		wp_send_json_error( array( 'message' => 'Pilih minimal satu bagian target yang ingin dipindai.' ), 400 );
	}

	$targets       = idn_fr_pro_collect_targets( $scopes, $novel_id, $chapter_filter );
	$matched_items = array();
	$total_matches = 0;

	foreach ( $targets as $t ) {
		$use_html_safe = $opts['html_safe'] && $t['htmlSafe'];
		$res           = idn_fr_pro_process_text( $t['text'], $compiled, $use_html_safe );
		if ( $res['count'] > 0 && $res['text'] !== $t['text'] ) {
			$total_matches  += $res['count'];
			$matched_items[] = array(
				'key'        => $t['key'],
				'table'      => $t['table'],
				'id'         => $t['id'],
				'field'      => $t['field'],
				'scopeLabel' => $t['scopeLabel'],
				'label'      => $t['label'],
				'htmlSafe'   => $t['htmlSafe'],
				'count'      => $res['count'],
				'snippets'   => idn_fr_pro_build_snippets( $t['text'], $compiled, $use_html_safe, 3 ),
				'viewUrl'    => $t['viewUrl'],
				'editUrl'    => $t['editUrl'],
			);
		}
	}

	wp_send_json_success(
		array(
			'scannedCount' => count( $targets ),
			'matchedItems' => $matched_items,
			'totalItems'   => count( $matched_items ),
			'totalMatches' => $total_matches,
		)
	);
}

add_action( 'wp_ajax_idn_fr_pro_execute_batch', 'idn_fr_pro_ajax_execute_batch' );
function idn_fr_pro_ajax_execute_batch() {
	check_ajax_referer( 'idn_fr_pro_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Khusus Administrator.' ), 403 );
	}

	list( $compiled, $opts ) = idn_fr_pro_parse_request_rules_and_opts();

	$raw_batch  = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : '[]';
	$batch      = json_decode( $raw_batch, true );
	$history_id = isset( $_POST['history_id'] ) ? absint( $_POST['history_id'] ) : 0;

	if ( ! is_array( $batch ) || empty( $batch ) ) {
		wp_send_json_error( array( 'message' => 'Daftar item kosong.' ), 400 );
	}

	// Buat atau lanjutkan catatan riwayat Undo
	$snapshots = array();
	if ( $history_id > 0 && get_post_type( $history_id ) === 'idn_fr_history' ) {
		$h_post    = get_post( $history_id );
		$decoded   = json_decode( (string) $h_post->post_content, true );
		$snapshots = is_array( $decoded ) ? $decoded : array();
	} else {
		$summary_parts = array();
		foreach ( array_slice( $compiled, 0, 3 ) as $r ) {
			$summary_parts[] = '"' . $r['find'] . '" → "' . $r['replace'] . '"';
		}
		if ( count( $compiled ) > 3 ) {
			$summary_parts[] = '(+' . ( count( $compiled ) - 3 ) . ' aturan lain)';
		}
		$history_id = wp_insert_post(
			array(
				'post_type'    => 'idn_fr_history',
				'post_status'  => 'publish',
				'post_title'   => implode( ', ', $summary_parts ),
				'post_content' => '[]',
				'post_author'  => get_current_user_id(),
			)
		);
		update_post_meta( $history_id, '_idn_fr_total_matches', 0 );
		update_post_meta( $history_id, '_idn_fr_undone', 0 );
		update_post_meta( $history_id, '_idn_fr_opts', $opts );
	}

	$batch_matches = 0;
	$batch_updated = 0;

	foreach ( $batch as $item ) {
		$table     = sanitize_key( $item['table'] ?? '' );
		$id        = absint( $item['id'] ?? 0 );
		$field     = sanitize_key( $item['field'] ?? '' );
		$label     = sanitize_text_field( $item['label'] ?? '' );
		$item_safe = ! empty( $item['htmlSafe'] );

		if ( ! $id || ! $table || ! $field ) {
			continue;
		}

		$old_val = idn_fr_pro_read_target_value( $table, $id, $field );
		$res     = idn_fr_pro_process_text( $old_val, $compiled, $opts['html_safe'] && $item_safe );

		if ( $res['count'] > 0 && $res['text'] !== $old_val ) {
			if ( idn_fr_pro_write_target_value( $table, $id, $field, $res['text'] ) ) {
				$batch_matches += $res['count'];
				$batch_updated++;
				$snapshots[] = array(
					'table' => $table,
					'id'    => $id,
					'field' => $field,
					'label' => $label,
					'old'   => $old_val,
					'count' => $res['count'],
				);
			}
		}
	}

	// Simpan snapshot ke riwayat Undo & pangkas riwayat lama (simpan 20 terakhir)
	if ( $history_id > 0 ) {
		global $wpdb;
		$wpdb->update(
			$wpdb->posts,
			array( 'post_content' => wp_json_encode( $snapshots ) ),
			array( 'ID' => (int) $history_id ),
			array( '%s' ),
			array( '%d' )
		);
		clean_post_cache( (int) $history_id );

		$prev_matches = (int) get_post_meta( $history_id, '_idn_fr_total_matches', true );
		update_post_meta( $history_id, '_idn_fr_total_matches', $prev_matches + $batch_matches );
		update_post_meta( $history_id, '_idn_fr_total_items', count( $snapshots ) );

		$old_histories = get_posts(
			array(
				'post_type'      => 'idn_fr_history',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'offset'         => 20,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);
		foreach ( $old_histories as $oh_id ) {
			wp_delete_post( $oh_id, true );
		}
	}

	wp_send_json_success(
		array(
			'historyId'    => (int) $history_id,
			'batchUpdated' => $batch_updated,
			'batchMatches' => $batch_matches,
		)
	);
}

add_action( 'wp_ajax_idn_fr_pro_get_history', 'idn_fr_pro_ajax_get_history' );
function idn_fr_pro_ajax_get_history() {
	check_ajax_referer( 'idn_fr_pro_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Khusus Administrator.' ), 403 );
	}

	$posts = get_posts(
		array(
			'post_type'      => 'idn_fr_history',
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	$list = array();
	foreach ( $posts as $p ) {
		$opts = get_post_meta( $p->ID, '_idn_fr_opts', true );
		$list[] = array(
			'id'           => (int) $p->ID,
			'summary'      => $p->post_title,
			'date'         => get_date_from_gmt( $p->post_date_gmt, 'd M Y, H:i' ),
			'totalItems'   => (int) get_post_meta( $p->ID, '_idn_fr_total_items', true ),
			'totalMatches' => (int) get_post_meta( $p->ID, '_idn_fr_total_matches', true ),
			'undone'       => (int) get_post_meta( $p->ID, '_idn_fr_undone', true ) === 1,
			'opts'         => is_array( $opts ) ? $opts : array(),
		);
	}

	wp_send_json_success( array( 'items' => $list ) );
}

add_action( 'wp_ajax_idn_fr_pro_undo', 'idn_fr_pro_ajax_undo' );
function idn_fr_pro_ajax_undo() {
	check_ajax_referer( 'idn_fr_pro_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Khusus Administrator.' ), 403 );
	}

	$hid = isset( $_POST['history_id'] ) ? absint( $_POST['history_id'] ) : 0;
	$hp  = $hid ? get_post( $hid ) : null;
	if ( ! $hp || $hp->post_type !== 'idn_fr_history' ) {
		wp_send_json_error( array( 'message' => 'Riwayat tidak ditemukan.' ), 404 );
	}
	if ( (int) get_post_meta( $hid, '_idn_fr_undone', true ) === 1 ) {
		wp_send_json_error( array( 'message' => 'Riwayat ini sudah pernah dibatalkan (Undo).' ), 400 );
	}

	$snapshots = json_decode( (string) $hp->post_content, true );
	if ( ! is_array( $snapshots ) || empty( $snapshots ) ) {
		wp_send_json_error( array( 'message' => 'Data snapshot kosong.' ), 400 );
	}

	$restored = 0;
	foreach ( array_reverse( $snapshots ) as $snap ) {
		if ( idn_fr_pro_write_target_value( $snap['table'], $snap['id'], $snap['field'], $snap['old'] ) ) {
			$restored++;
		}
	}

	update_post_meta( $hid, '_idn_fr_undone', 1 );
	wp_send_json_success(
		array(
			'message'  => 'Berhasil mengembalikan ' . $restored . ' item ke kondisi semula.',
			'restored' => $restored,
		)
	);
}

add_action( 'wp_ajax_idn_fr_pro_save_preset', 'idn_fr_pro_ajax_save_preset' );
function idn_fr_pro_ajax_save_preset() {
	check_ajax_referer( 'idn_fr_pro_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Khusus Administrator.' ), 403 );
	}

	$name  = isset( $_POST['name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['name'] ) ) ) : '';
	$rules = json_decode( isset( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : '[]', true );
	$opts  = json_decode( isset( $_POST['opts'] ) ? wp_unslash( $_POST['opts'] ) : '{}', true );

	if ( $name === '' || ! is_array( $rules ) || empty( $rules ) ) {
		wp_send_json_error( array( 'message' => 'Nama preset dan minimal 1 aturan wajib diisi.' ), 400 );
	}

	$presets = get_option( 'idn_fr_pro_presets', array() );
	if ( ! is_array( $presets ) ) {
		$presets = array();
	}

	$id = 'p_' . time() . '_' . wp_rand( 100, 999 );
	$presets[ $id ] = array(
		'id'    => $id,
		'name'  => $name,
		'rules' => $rules,
		'opts'  => is_array( $opts ) ? $opts : array(),
	);

	update_option( 'idn_fr_pro_presets', $presets, false );
	wp_send_json_success( array( 'presets' => $presets ) );
}

add_action( 'wp_ajax_idn_fr_pro_delete_preset', 'idn_fr_pro_ajax_delete_preset' );
function idn_fr_pro_ajax_delete_preset() {
	check_ajax_referer( 'idn_fr_pro_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Khusus Administrator.' ), 403 );
	}

	$pid     = isset( $_POST['preset_id'] ) ? sanitize_key( wp_unslash( $_POST['preset_id'] ) ) : '';
	$presets = get_option( 'idn_fr_pro_presets', array() );
	if ( is_array( $presets ) && isset( $presets[ $pid ] ) ) {
		unset( $presets[ $pid ] );
		update_option( 'idn_fr_pro_presets', $presets, false );
	}
	wp_send_json_success( array( 'presets' => is_array( $presets ) ? $presets : array() ) );
}

/* ==========================================================================
   6. RENDER HALAMAN DASHBOARD WP ADMIN
   ========================================================================== */
function idn_fr_pro_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Halaman ini khusus untuk Administrator.' );
	}

	$novels = get_posts(
		array(
			'post_type'      => 'wp-manga',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 300,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	?>
	<div class="wrap idn-fr-wrap">
		<div class="idn-fr-header">
			<div>
				<h1>🔍 Find &amp; Replace Pro</h1>
				<p>Ubah istilah, nama karakter, atau teks di seluruh isi chapter bacaan maupun luar chapter secara presisi, aman dari tag HTML, dan dilengkapi Undo 1-klik.</p>
			</div>
			<div class="idn-fr-tabs">
				<button type="button" class="idn-fr-tab is-active" data-fr-tab="editor">⚡ Cari &amp; Ganti</button>
				<button type="button" class="idn-fr-tab" data-fr-tab="presets">📌 Preset Aturan</button>
				<button type="button" class="idn-fr-tab" data-fr-tab="history">↩️ Riwayat &amp; Undo</button>
			</div>
		</div>

		<!-- TAB 1: EDITOR CARI & GANTI -->
		<div id="idn-fr-panel-editor" class="idn-fr-panel is-active">
			<div class="idn-fr-grid">
				<!-- KOLOM KIRI: ATURAN & OPSI -->
				<div class="idn-fr-card">
					<div class="idn-fr-card-head">
						<h2>1. Kata / Istilah yang Dicari &amp; Diganti</h2>
						<div class="idn-fr-head-btns">
							<button type="button" id="idn-fr-toggle-bulk" class="button button-small">📋 Impor Massal</button>
							<button type="button" id="idn-fr-add-rule" class="button button-small button-primary">＋ Tambah Baris</button>
						</div>
					</div>

					<!-- Laci Impor Massal (Format: Lama => Baru atau RULE) -->
					<div id="idn-fr-bulk-drawer" class="idn-fr-bulk-drawer" hidden>
						<label>Tempel daftar pasangan istilah (1 pasang per baris, pisahkan dengan <code>=&gt;</code> atau <code>-&gt;</code> atau <code>=</code>):</label>
						<textarea id="idn-fr-bulk-text" rows="4" placeholder="Contoh:&#10;saya => aku&#10;Saya => Aku&#10;Hero -> Pahlawan"></textarea>
						<div class="idn-fr-bulk-actions">
							<button type="button" id="idn-fr-apply-bulk" class="button button-primary button-small">Masukkan ke Daftar</button>
							<button type="button" id="idn-fr-cancel-bulk" class="button button-small">Tutup</button>
						</div>
					</div>

					<div id="idn-fr-rules-list" class="idn-fr-rules-list"></div>

					<hr class="idn-fr-sep">

					<h2>2. Sifat Pencocokan Teks</h2>
					<div class="idn-fr-opts-grid">
						<label class="idn-fr-opt-pill">
							<input type="checkbox" id="idn-opt-whole" checked>
							<span>
								<strong>Kata Utuh (Whole Word)</strong>
								<small><code>saya</code> → <code>aku</code> tidak merusak <code>sayang</code></small>
							</span>
						</label>

						<label class="idn-fr-opt-pill">
							<input type="checkbox" id="idn-opt-case" checked>
							<span>
								<strong>Sensitif Kapital (Case Sensitive)</strong>
								<small>Membedakan <code>Saya</code>, <code>saya</code>, dan <code>SAYA</code></small>
							</span>
						</label>

						<label class="idn-fr-opt-pill" id="idn-opt-smart-wrap">
							<input type="checkbox" id="idn-opt-smart">
							<span>
								<strong>Ikuti Kapitalisasi Asli (Smart Case)</strong>
								<small>Aktif jika Sensitif Kapital dimatikan (<code>Hero</code>→<code>Pahlawan</code>, <code>hero</code>→<code>pahlawan</code>)</small>
							</span>
						</label>

						<label class="idn-fr-opt-pill">
							<input type="checkbox" id="idn-opt-html" checked>
							<span>
								<strong>Lindungi Tag HTML (Disarankan)</strong>
								<small>Hanya mengubah teks bacaan, tidak merusak link/gambar/class</small>
							</span>
						</label>

						<label class="idn-fr-opt-pill">
							<input type="checkbox" id="idn-opt-regex">
							<span>
								<strong>Mode Regex (Lanjutan)</strong>
								<small>Dukung pola <code>\d+</code>, <code>(grup)</code>, dan <code>$1</code></small>
							</span>
						</label>
					</div>
				</div>

				<!-- KOLOM KANAN: CAKUPAN BAGIAN WEB -->
				<div class="idn-fr-card">
					<h2>3. Pilih Bagian Web yang Akan Diubah</h2>
					<div class="idn-fr-scope-list">
						<label class="idn-fr-scope-item">
							<input type="checkbox" class="idn-fr-scope" value="chapter_content" checked>
							<span><strong>📖 Isi Teks Chapter Bacaan</strong><small>Seluruh isi teks cerita di dalam chapter novel</small></span>
						</label>
						<label class="idn-fr-scope-item">
							<input type="checkbox" class="idn-fr-scope" value="chapter_titles">
							<span><strong>📑 Judul &amp; Sub-judul Chapter</strong><small>Nama chapter di daftar isi dan header baca</small></span>
						</label>
						<label class="idn-fr-scope-item">
							<input type="checkbox" class="idn-fr-scope" value="novel_info">
							<span><strong>📚 Info Novel (Judul, Sinopsis &amp; Alternatif)</strong><small>Halaman profil novel (wp-manga)</small></span>
						</label>
						<label class="idn-fr-scope-item">
							<input type="checkbox" class="idn-fr-scope" value="pages_posts">
							<span><strong>📄 Halaman &amp; Postingan Web</strong><small>Seluruh Page &amp; Post di luar chapter</small></span>
						</label>
						<label class="idn-fr-scope-item">
							<input type="checkbox" class="idn-fr-scope" value="announcements_requests">
							<span><strong>📢 Pengumuman &amp; Request Novel</strong><small>Teks pada halaman Pengumuman dan Papan Request</small></span>
						</label>
						<label class="idn-fr-scope-item">
							<input type="checkbox" class="idn-fr-scope" value="comments">
							<span><strong>💬 Komentar Pembaca</strong><small>Isi komentar di forum novel &amp; per chapter</small></span>
						</label>
					</div>

					<hr class="idn-fr-sep">

					<h2>4. Filter Spesifik (Opsional)</h2>
					<div class="idn-fr-filter-field">
						<label for="idn-fr-novel">Batasi ke Novel Tertentu</label>
						<select id="idn-fr-novel">
							<option value="0">— Semua Novel di Idnoveland —</option>
							<?php foreach ( $novels as $nv ) : ?>
								<option value="<?php echo intval( $nv->ID ); ?>"><?php echo esc_html( $nv->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="idn-fr-filter-field">
						<label for="idn-fr-chap-filter">Saring Nama Chapter (opsional)</label>
						<input type="text" id="idn-fr-chap-filter" placeholder="Contoh: Chapter 10 (kosongkan untuk semua bab)">
					</div>

					<div class="idn-fr-action-bar">
						<button type="button" id="idn-fr-btn-preview" class="button button-primary button-large">🔎 Pratinjau Hasil (Dry Run)</button>
						<button type="button" id="idn-fr-btn-save-preset" class="button button-secondary button-large">📌 Simpan Preset</button>
					</div>
				</div>
			</div>

			<!-- AREA STATUS, PROGRESS BAR & HASIL PRATINJAU -->
			<div id="idn-fr-status-box" class="idn-fr-status-box" hidden></div>

			<div id="idn-fr-progress-wrap" class="idn-fr-progress-wrap" hidden>
				<div class="idn-fr-progress-meta">
					<span id="idn-fr-progress-label">Memproses penggantian...</span>
					<strong id="idn-fr-progress-pct">0%</strong>
				</div>
				<div class="idn-fr-progress-bar"><span id="idn-fr-progress-fill" style="width:0%"></span></div>
			</div>

			<div id="idn-fr-results-card" class="idn-fr-card idn-fr-results-card" hidden>
				<div class="idn-fr-results-head">
					<div>
						<h2 id="idn-fr-results-title">Hasil Pratinjau</h2>
						<p id="idn-fr-results-sub"></p>
					</div>
					<div class="idn-fr-results-actions">
						<label class="idn-fr-check-all"><input type="checkbox" id="idn-fr-select-all" checked> Pilih Semua</label>
						<button type="button" id="idn-fr-btn-execute" class="button button-primary button-large">⚡ Eksekusi Ganti Terpilih</button>
					</div>
				</div>
				<div id="idn-fr-results-list" class="idn-fr-results-list"></div>
			</div>
		</div>

		<!-- TAB 2: PRESET ATURAN -->
		<div id="idn-fr-panel-presets" class="idn-fr-panel">
			<div class="idn-fr-card">
				<h2>📌 Preset Aturan Tersimpan</h2>
				<p class="description">Klik <strong>Muat</strong> untuk langsung mengisi ulang daftar Cari &amp; Ganti beserta opsinya ke tab editor.</p>
				<div id="idn-fr-presets-list" class="idn-fr-presets-list"></div>
			</div>
		</div>

		<!-- TAB 3: RIWAYAT & UNDO 1-KLIK -->
		<div id="idn-fr-panel-history" class="idn-fr-panel">
			<div class="idn-fr-card">
				<div class="idn-fr-card-head">
					<div>
						<h2>↩️ Riwayat Penggantian &amp; Undo 1-Klik</h2>
						<p class="description">Sistem otomatis menyimpan 20 riwayat eksekusi terakhir lengkap dengan salinan teks asli sebelum diubah.</p>
					</div>
					<button type="button" id="idn-fr-refresh-history" class="button">↻ Segarkan</button>
				</div>
				<div id="idn-fr-history-list" class="idn-fr-history-list">Memuat riwayat...</div>
			</div>
		</div>
	</div>
	<?php
}