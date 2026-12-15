<?php
/**
 * Idnoveland: Pusat Pengumuman, Changelog & Notifikasi Header Lengkap
 * File: madara-child/inc/announcements.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. KONFIGURASI KATEGORI, REAKSI & HELPER
   ========================================================================== */
function idnoveland_ann_get_categories() {
	return array(
		'feature'     => array( 'label' => 'Fitur Baru', 'icon' => '✨' ),
		'news'        => array( 'label' => 'Kabar & Info', 'icon' => '📢' ),
		'novel'       => array( 'label' => 'Update Novel', 'icon' => '📚' ),
		'event'       => array( 'label' => 'Event', 'icon' => '🎉' ),
		'maintenance' => array( 'label' => 'Perbaikan', 'icon' => '🛠️' ),
	);
}

function idnoveland_ann_get_reactions() {
	return array(
		'party' => array( 'icon' => '🎉', 'label' => 'Mantap' ),
		'fire'  => array( 'icon' => '🔥', 'label' => 'Keren' ),
		'love'  => array( 'icon' => '❤️', 'label' => 'Suka' ),
		'clap'  => array( 'icon' => '👏', 'label' => 'Apresiasi' ),
		'eyes'  => array( 'icon' => '👀', 'label' => 'Menarik' ),
	);
}

function idnoveland_ann_get_page_url() {
	$page_id = (int) get_option( 'idn_announcement_page_id', 0 );
	if ( $page_id > 0 && get_post_status( $page_id ) === 'publish' ) {
		return get_permalink( $page_id );
	}
	$page = get_page_by_path( 'pengumuman' );
	if ( $page && $page->post_status === 'publish' ) {
		return get_permalink( $page->ID );
	}
	return home_url( '/pengumuman/' );
}

function idnoveland_ann_is_page() {
	if ( is_page( 'pengumuman' ) ) {
		return true;
	}
	$page_id = (int) get_option( 'idn_announcement_page_id', 0 );
	if ( $page_id > 0 && is_page( $page_id ) ) {
		return true;
	}
	global $post;
	if ( $post && is_singular() && has_shortcode( (string) $post->post_content, 'idn_announcements' ) ) {
		return true;
	}
	return false;
}

/* ==========================================================================
   2. DAFTARKAN CPT PENYIMPANAN & BUAT HALAMAN /pengumuman/ OTOMATIS
   ========================================================================== */
add_action( 'init', 'idnoveland_ann_register_cpt_and_page', 13 );
function idnoveland_ann_register_cpt_and_page() {
	register_post_type(
		'idn_announcement',
		array(
			'labels'          => array(
				'name'          => 'Pengumuman',
				'singular_name' => 'Pengumuman',
			),
			'public'          => false,
			'show_ui'         => false,
			'capability_type' => 'post',
			'supports'        => array( 'title', 'editor', 'author' ),
		)
	);

	$saved_id = (int) get_option( 'idn_announcement_page_id', 0 );
	if ( $saved_id > 0 && get_post_status( $saved_id ) === 'publish' ) {
		return;
	}

	$existing = get_page_by_path( 'pengumuman' );
	if ( $existing && $existing->post_status !== 'trash' ) {
		update_option( 'idn_announcement_page_id', (int) $existing->ID );
		return;
	}

	if ( ! get_transient( 'idn_ann_page_init_lock' ) ) {
		set_transient( 'idn_ann_page_init_lock', 1, 5 * MINUTE_IN_SECONDS );
		$new_id = wp_insert_post(
			array(
				'post_title'     => 'Pengumuman & Pembaruan',
				'post_name'      => 'pengumuman',
				'post_content'   => '[idn_announcements]',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
			)
		);
		if ( $new_id && ! is_wp_error( $new_id ) ) {
			update_option( 'idn_announcement_page_id', (int) $new_id );
		}
	}
}

add_filter( 'body_class', 'idnoveland_ann_body_class' );
function idnoveland_ann_body_class( $classes ) {
	if ( idnoveland_ann_is_page() ) {
		$classes[] = 'idn-announcement-page';
	}
	return $classes;
}

/* ==========================================================================
   3. FORMATTER TEKS PENGUMUMAN & SERIALISASI DATA
   ========================================================================== */
function idnoveland_ann_format_content( $raw ) {
	$lines = preg_split( '/\r\n|\r|\n/', trim( (string) $raw ) );
	$html  = '';
	$in_ul = false;

	$inline_fmt = function ( $str ) {
		$s = esc_html( $str );
		// Tebal **teks** dan miring *teks*
		$s = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $s );
		$s = preg_replace( '/\*(.+?)\*/s', '<em>$1</em>', $s );
		// Kode singkat `teks`
		$s = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $s );
		// Tautan otomatis https://...
		$s = preg_replace(
			'/(https?:\/\/[^\s<]+)/i',
			'<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>',
			$s
		);
		return $s;
	};

	foreach ( $lines as $line ) {
		$trim = trim( $line );
		if ( $trim === '' ) {
			if ( $in_ul ) {
				$html .= '</ul>';
				$in_ul = false;
			}
			continue;
		}

		if ( preg_match( '/^[-•*]\s+(.+)$/u', $trim, $m ) ) {
			if ( ! $in_ul ) {
				$html .= '<ul>';
				$in_ul = true;
			}
			$html .= '<li>' . $inline_fmt( $m[1] ) . '</li>';
		} else {
			if ( $in_ul ) {
				$html .= '</ul>';
				$in_ul = false;
			}
			$html .= '<p>' . $inline_fmt( $trim ) . '</p>';
		}
	}

	if ( $in_ul ) {
		$html .= '</ul>';
	}

	return $html;
}

function idnoveland_ann_relative_time( $gmt ) {
	$ts   = strtotime( $gmt . ' UTC' );
	$diff = max( 1, time() - $ts );
	if ( $diff < 60 ) {
		return 'Baru saja';
	} elseif ( $diff < HOUR_IN_SECONDS ) {
		return floor( $diff / MINUTE_IN_SECONDS ) . ' menit lalu';
	} elseif ( $diff < DAY_IN_SECONDS ) {
		return floor( $diff / HOUR_IN_SECONDS ) . ' jam lalu';
	} elseif ( $diff < 7 * DAY_IN_SECONDS ) {
		return floor( $diff / DAY_IN_SECONDS ) . ' hari lalu';
	}
	return wp_date( 'd M Y', $ts );
}

function idnoveland_ann_is_expired( $post_id ) {
	$exp = trim( (string) get_post_meta( $post_id, '_idn_ann_expires', true ) );
	if ( $exp === '' ) {
		return false;
	}
	$exp_ts = strtotime( $exp . ' 23:59:59' );
	return $exp_ts && ( current_time( 'timestamp' ) > $exp_ts );
}

function idnoveland_ann_voter_key() {
	if ( is_user_logged_in() ) {
		return 'u_' . get_current_user_id();
	}
	$tok = isset( $_POST['visitor_token'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor_token'] ) ) : '';
	if ( strlen( $tok ) >= 12 ) {
		return 't_' . substr( hash( 'sha256', $tok ), 0, 24 );
	}
	$ip = sanitize_text_field( wp_unslash( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ) );
	return 'g_' . substr( hash( 'sha256', wp_salt( 'auth' ) . '|idn_ann|' . $ip ), 0, 24 );
}

function idnoveland_ann_serialize( $post, $voter_key = '' ) {
	$pid        = (int) $post->ID;
	$cat        = (string) get_post_meta( $pid, '_idn_ann_cat', true ) ?: 'news';
	$version    = (string) get_post_meta( $pid, '_idn_ann_version', true );
	$image      = (string) get_post_meta( $pid, '_idn_ann_image', true );
	$cta_label  = (string) get_post_meta( $pid, '_idn_ann_cta_label', true );
	$cta_url    = (string) get_post_meta( $pid, '_idn_ann_cta_url', true );
	$pinned     = (int) get_post_meta( $pid, '_idn_ann_pinned', true ) === 1;
	$banner     = (int) get_post_meta( $pid, '_idn_ann_banner', true ) === 1;
	$expires    = (string) get_post_meta( $pid, '_idn_ann_expires', true );
	$views      = (int) get_post_meta( $pid, '_idn_ann_views', true );
	$react_cnts = get_post_meta( $pid, '_idn_ann_react_counts', true );
	$reactors   = get_post_meta( $pid, '_idn_ann_reactors', true );

	if ( ! is_array( $react_cnts ) ) {
		$react_cnts = array();
	}
	if ( ! is_array( $reactors ) ) {
		$reactors = array();
	}

	$my_reacts = array();
	if ( $voter_key ) {
		foreach ( $reactors as $rkey => $rlist ) {
			if ( is_array( $rlist ) && ! empty( $rlist[ $voter_key ] ) ) {
				$my_reacts[] = $rkey;
			}
		}
	}

	$u           = $post->post_author ? get_userdata( $post->post_author ) : null;
	$author_name = $u ? $u->display_name : 'Tim Idnoveland';
	$avatar      = get_avatar_url( $u ? $u->ID : 0, array( 'size' => 64 ) );

	$plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $post->post_content ) ) );
	$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $plain ) : strlen( $plain );
	$short = $len > 155
		? ( function_exists( 'mb_substr' ) ? mb_substr( $plain, 0, 155 ) : substr( $plain, 0, 155 ) ) . '…'
		: $plain;

	return array(
		'id'         => $pid,
		'title'      => $post->post_title,
		'category'   => $cat,
		'version'    => $version,
		'image'      => $image,
		'ctaLabel'   => $cta_label,
		'ctaUrl'     => $cta_url,
		'pinned'     => $pinned,
		'banner'     => $banner,
		'expires'    => $expires,
		'views'      => max( 0, $views ),
		'reactions'  => $react_cnts,
		'myReacts'   => $my_reacts,
		'excerpt'    => $short,
		'html'       => idnoveland_ann_format_content( $post->post_content ),
		'author'     => $author_name,
		'avatar'     => $avatar,
		'dateFull'   => wp_date( 'd M Y, H:i', strtotime( $post->post_date_gmt . ' UTC' ) ),
		'timeAgo'    => idnoveland_ann_relative_time( $post->post_date_gmt ),
		'timestamp'  => strtotime( $post->post_date_gmt . ' UTC' ),
		'shareUrl'   => add_query_arg( 'lihat', $pid, idnoveland_ann_get_page_url() ),
	);
}

/* ==========================================================================
   4. SHORTCODE [idn_announcements] & MUAT ASET GLOBAL (LONCENG + LACI + BOARD)
   ========================================================================== */
add_shortcode( 'idn_announcements', 'idnoveland_ann_render_shortcode' );
function idnoveland_ann_render_shortcode() {
	return '<div id="idn-ann-board" class="idn-ann-board"><div class="idn-ann-skeleton">Memuat daftar pengumuman...</div></div>';
}

add_action( 'wp_enqueue_scripts', 'idnoveland_ann_enqueue_assets', 107 );
function idnoveland_ann_enqueue_assets() {
	if ( is_admin() ) {
		return;
	}

	$dir      = get_stylesheet_directory();
	$uri      = get_stylesheet_directory_uri();
	$css_path = $dir . '/assets/css/announcements.css';
	$js_path  = $dir . '/assets/js/announcements.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style(
			'idn-announcements',
			$uri . '/assets/css/announcements.css',
			array( 'idnoveland-child-style' ),
			filemtime( $css_path )
		);
	}

	if ( file_exists( $js_path ) ) {
		wp_enqueue_script(
			'idn-announcements',
			$uri . '/assets/js/announcements.js',
			array(),
			filemtime( $js_path ),
			true
		);

		// Ambil ringkasan terbaru untuk Lonceng Header & Spanduk Kilat (ringan)
		$recent_posts = get_posts(
			array(
				'post_type'      => 'idn_announcement',
				'post_status'    => 'publish',
				'posts_per_page' => 15,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$active_banner = null;
		$recent_ids    = array();
		foreach ( $recent_posts as $rp ) {
			if ( idnoveland_ann_is_expired( $rp->ID ) ) {
				continue;
			}
			$recent_ids[] = (int) $rp->ID;
			if ( ! $active_banner && (int) get_post_meta( $rp->ID, '_idn_ann_banner', true ) === 1 ) {
				$cats          = idnoveland_ann_get_categories();
				$c_key         = (string) get_post_meta( $rp->ID, '_idn_ann_cat', true ) ?: 'news';
				$active_banner = array(
					'id'       => (int) $rp->ID,
					'title'    => $rp->post_title,
					'category' => $c_key,
					'catIcon'  => isset( $cats[ $c_key ] ) ? $cats[ $c_key ]['icon'] : '📢',
					'catLabel' => isset( $cats[ $c_key ] ) ? $cats[ $c_key ]['label'] : 'Info',
					'ctaLabel' => (string) get_post_meta( $rp->ID, '_idn_ann_cta_label', true ),
					'ctaUrl'   => (string) get_post_meta( $rp->ID, '_idn_ann_cta_url', true ),
					'shareUrl' => add_query_arg( 'lihat', (int) $rp->ID, idnoveland_ann_get_page_url() ),
				);
			}
		}

		wp_localize_script(
			'idn-announcements',
			'IDN_ANN_CFG',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'pageUrl'     => idnoveland_ann_get_page_url(),
				'isAnnPage'   => idnoveland_ann_is_page(),
				'isAdmin'     => current_user_can( 'edit_posts' ),
				'adminUrl'    => admin_url( 'edit.php?post_type=wp-manga&page=idnoveland-announcements' ),
				'categories'  => idnoveland_ann_get_categories(),
				'reactions'   => idnoveland_ann_get_reactions(),
				'recentIds'   => $recent_ids,
				'banner'      => $active_banner,
			)
		);
	}
}

/* ==========================================================================
   5. ENDPOINT AJAX: AMBIL DAFTAR, REAKSI & CATAT TAYANGAN
   ========================================================================== */
add_action( 'wp_ajax_idn_ann_fetch', 'idnoveland_ajax_ann_fetch' );
add_action( 'wp_ajax_nopriv_idn_ann_fetch', 'idnoveland_ajax_ann_fetch' );
function idnoveland_ajax_ann_fetch() {
	$cat       = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : 'all';
	$keyword   = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
	$page      = max( 1, isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1 );
	$per_page  = max( 5, min( 30, isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 10 ) );
	$voter_key = idnoveland_ann_voter_key();

	$all_posts = get_posts(
		array(
			'post_type'      => 'idn_announcement',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	$counts = array(
		'all'         => 0,
		'feature'     => 0,
		'news'        => 0,
		'novel'       => 0,
		'event'       => 0,
		'maintenance' => 0,
	);

	$items    = array();
	$kw_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $keyword ) : strtolower( $keyword );

	foreach ( $all_posts as $p ) {
		if ( idnoveland_ann_is_expired( $p->ID ) ) {
			continue;
		}
		$item = idnoveland_ann_serialize( $p, $voter_key );
		$counts['all']++;
		if ( isset( $counts[ $item['category'] ] ) ) {
			$counts[ $item['category'] ]++;
		}

		if ( $cat !== 'all' && $item['category'] !== $cat ) {
			continue;
		}
		if ( $kw_lower !== '' ) {
			$hay = $item['title'] . ' ' . $item['version'] . ' ' . $item['excerpt'] . ' ' . $p->post_content;
			$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
			if ( strpos( $hay, $kw_lower ) === false ) {
				continue;
			}
		}
		$items[] = $item;
	}

	// Urutkan: Pinned paling atas, lalu terbaru
	usort(
		$items,
		function ( $a, $b ) {
			if ( $a['pinned'] !== $b['pinned'] ) {
				return $a['pinned'] ? -1 : 1;
			}
			return $b['timestamp'] <=> $a['timestamp'];
		}
	);

	$total   = count( $items );
	$offset  = ( $page - 1 ) * $per_page;
	$paged   = array_slice( $items, $offset, $per_page );
	$hasMore = ( $offset + $per_page ) < $total;

	wp_send_json_success(
		array(
			'items'   => $paged,
			'hasMore' => $hasMore,
			'total'   => $total,
			'counts'  => $counts,
		)
	);
}

add_action( 'wp_ajax_idn_ann_react', 'idnoveland_ajax_ann_react' );
add_action( 'wp_ajax_nopriv_idn_ann_react', 'idnoveland_ajax_ann_react' );
function idnoveland_ajax_ann_react() {
	$ann_id    = isset( $_POST['ann_id'] ) ? absint( $_POST['ann_id'] ) : 0;
	$rkey      = isset( $_POST['react_key'] ) ? sanitize_key( wp_unslash( $_POST['react_key'] ) ) : '';
	$allowed   = array_keys( idnoveland_ann_get_reactions() );
	$voter_key = idnoveland_ann_voter_key();

	if ( ! $ann_id || get_post_type( $ann_id ) !== 'idn_announcement' || ! in_array( $rkey, $allowed, true ) ) {
		wp_send_json_error( array( 'message' => 'Permintaan reaksi tidak valid.' ), 400 );
	}

	$reactors = get_post_meta( $ann_id, '_idn_ann_reactors', true );
	if ( ! is_array( $reactors ) ) {
		$reactors = array();
	}
	if ( ! isset( $reactors[ $rkey ] ) || ! is_array( $reactors[ $rkey ] ) ) {
		$reactors[ $rkey ] = array();
	}

	if ( ! empty( $reactors[ $rkey ][ $voter_key ] ) ) {
		unset( $reactors[ $rkey ][ $voter_key ] );
	} else {
		$reactors[ $rkey ][ $voter_key ] = 1;
	}

	$counts    = array();
	$my_reacts = array();
	foreach ( $allowed as $k ) {
		$cnt = isset( $reactors[ $k ] ) && is_array( $reactors[ $k ] ) ? count( $reactors[ $k ] ) : 0;
		if ( $cnt > 0 ) {
			$counts[ $k ] = $cnt;
		}
		if ( ! empty( $reactors[ $k ][ $voter_key ] ) ) {
			$my_reacts[] = $k;
		}
	}

	update_post_meta( $ann_id, '_idn_ann_reactors', $reactors );
	update_post_meta( $ann_id, '_idn_ann_react_counts', $counts );

	wp_send_json_success(
		array(
			'reactions' => $counts,
			'myReacts'  => $my_reacts,
		)
	);
}

add_action( 'wp_ajax_idn_ann_view', 'idnoveland_ajax_ann_view' );
add_action( 'wp_ajax_nopriv_idn_ann_view', 'idnoveland_ajax_ann_view' );
function idnoveland_ajax_ann_view() {
	$ann_id = isset( $_POST['ann_id'] ) ? absint( $_POST['ann_id'] ) : 0;
	if ( ! $ann_id || get_post_type( $ann_id ) !== 'idn_announcement' ) {
		wp_send_json_error( array( 'message' => 'Tidak ditemukan.' ), 404 );
	}
	$views = (int) get_post_meta( $ann_id, '_idn_ann_views', true ) + 1;
	update_post_meta( $ann_id, '_idn_ann_views', $views );
	wp_send_json_success( array( 'views' => $views ) );
}

/* ==========================================================================
   6. MENU KELOLA PENGUMUMAN DI WP ADMIN -> NOVEL -> PENGUMUMAN
   ========================================================================== */
add_action( 'admin_menu', 'idnoveland_ann_admin_menu' );
function idnoveland_ann_admin_menu() {
	add_submenu_page(
		'edit.php?post_type=wp-manga',
		'Pengumuman & Changelog Idnoveland',
		'Pengumuman',
		'edit_posts',
		'idnoveland-announcements',
		'idnoveland_ann_render_admin_page'
	);
}

add_action( 'admin_enqueue_scripts', 'idnoveland_ann_admin_media_enqueue' );
function idnoveland_ann_admin_media_enqueue( $hook ) {
	if ( strpos( (string) $hook, 'idnoveland-announcements' ) !== false ) {
		wp_enqueue_media();
	}
}

function idnoveland_ann_render_admin_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Akses ditolak.' );
	}

	$base_url = admin_url( 'edit.php?post_type=wp-manga&page=idnoveland-announcements' );

	// A. Tangani Aksi Cepat (Hapus, Toggle Pin, Toggle Spanduk)
	if ( isset( $_GET['ann_act'], $_GET['aid'], $_GET['_wpnonce'] ) ) {
		$aid = absint( $_GET['aid'] );
		$act = sanitize_key( wp_unslash( $_GET['ann_act'] ) );
		if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'idn_ann_act_' . $aid ) && get_post_type( $aid ) === 'idn_announcement' ) {
			if ( $act === 'delete' ) {
				wp_trash_post( $aid );
				echo '<div class="updated notice is-dismissible"><p>Pengumuman dihapus.</p></div>';
			} elseif ( $act === 'toggle_pin' ) {
				$cur = (int) get_post_meta( $aid, '_idn_ann_pinned', true );
				update_post_meta( $aid, '_idn_ann_pinned', $cur ? 0 : 1 );
				echo '<div class="updated notice is-dismissible"><p>Status sematan (Pin) diperbarui.</p></div>';
			} elseif ( $act === 'toggle_banner' ) {
				$cur = (int) get_post_meta( $aid, '_idn_ann_banner', true );
				update_post_meta( $aid, '_idn_ann_banner', $cur ? 0 : 1 );
				echo '<div class="updated notice is-dismissible"><p>Status Spanduk Atas diperbarui.</p></div>';
			}
		}
	}

	// B. Simpan Form Tambah / Edit Pengumuman
	if ( isset( $_POST['idn_ann_save'] ) && check_admin_referer( 'idn_ann_form_action', 'idn_ann_form_nonce' ) ) {
		$edit_id   = absint( $_POST['ann_id'] ?? 0 );
		$title     = trim( sanitize_text_field( wp_unslash( $_POST['ann_title'] ?? '' ) ) );
		$content   = trim( sanitize_textarea_field( wp_unslash( $_POST['ann_content'] ?? '' ) ) );
		$cat       = sanitize_key( wp_unslash( $_POST['ann_cat'] ?? 'news' ) );
		$version   = trim( sanitize_text_field( wp_unslash( $_POST['ann_version'] ?? '' ) ) );
		$image     = esc_url_raw( trim( wp_unslash( $_POST['ann_image'] ?? '' ) ) );
		$cta_label = trim( sanitize_text_field( wp_unslash( $_POST['ann_cta_label'] ?? '' ) ) );
		$cta_url   = esc_url_raw( trim( wp_unslash( $_POST['ann_cta_url'] ?? '' ) ) );
		$expires   = trim( sanitize_text_field( wp_unslash( $_POST['ann_expires'] ?? '' ) ) );
		$pinned    = ! empty( $_POST['ann_pinned'] ) ? 1 : 0;
		$banner    = ! empty( $_POST['ann_banner'] ) ? 1 : 0;

		if ( $title === '' || $content === '' ) {
			echo '<div class="error notice is-dismissible"><p>Judul dan isi pengumuman wajib diisi.</p></div>';
		} else {
			$post_arr = array(
				'post_type'    => 'idn_announcement',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
			);

			if ( $edit_id > 0 && get_post_type( $edit_id ) === 'idn_announcement' ) {
				$post_arr['ID'] = $edit_id;
				$saved_id       = wp_update_post( $post_arr );
				$msg            = 'Pengumuman berhasil diperbarui.';
			} else {
				$post_arr['post_author'] = get_current_user_id();
				$saved_id                = wp_insert_post( $post_arr );
				$msg                     = 'Pengumuman baru berhasil diterbitkan! Notifikasi lonceng pembaca otomatis menyala.';
			}

			if ( $saved_id && ! is_wp_error( $saved_id ) ) {
				// Jika spanduk atas diaktifkan, matikan spanduk lain agar hanya 1 yang tampil rapi
				if ( $banner === 1 ) {
					$old_banners = get_posts(
						array(
							'post_type'      => 'idn_announcement',
							'post_status'    => 'publish',
							'posts_per_page' => 20,
							'fields'         => 'ids',
							'meta_key'       => '_idn_ann_banner',
							'meta_value'     => '1',
						)
					);
					foreach ( $old_banners as $ob ) {
						if ( (int) $ob !== (int) $saved_id ) {
							update_post_meta( $ob, '_idn_ann_banner', 0 );
						}
					}
				}

				update_post_meta( $saved_id, '_idn_ann_cat', $cat );
				update_post_meta( $saved_id, '_idn_ann_version', $version );
				update_post_meta( $saved_id, '_idn_ann_image', $image );
				update_post_meta( $saved_id, '_idn_ann_cta_label', $cta_label );
				update_post_meta( $saved_id, '_idn_ann_cta_url', $cta_url );
				update_post_meta( $saved_id, '_idn_ann_expires', $expires );
				update_post_meta( $saved_id, '_idn_ann_pinned', $pinned );
				update_post_meta( $saved_id, '_idn_ann_banner', $banner );

				echo '<div class="updated notice is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
			}
		}
	}

	// Muat data jika sedang dalam mode Edit
	$editing = null;
	if ( isset( $_GET['edit_id'] ) ) {
		$eid = absint( $_GET['edit_id'] );
		$ep  = get_post( $eid );
		if ( $ep && $ep->post_type === 'idn_announcement' ) {
			$editing = array(
				'id'        => $eid,
				'title'     => $ep->post_title,
				'content'   => $ep->post_content,
				'cat'       => get_post_meta( $eid, '_idn_ann_cat', true ) ?: 'news',
				'version'   => get_post_meta( $eid, '_idn_ann_version', true ),
				'image'     => get_post_meta( $eid, '_idn_ann_image', true ),
				'cta_label' => get_post_meta( $eid, '_idn_ann_cta_label', true ),
				'cta_url'   => get_post_meta( $eid, '_idn_ann_cta_url', true ),
				'expires'   => get_post_meta( $eid, '_idn_ann_expires', true ),
				'pinned'    => (int) get_post_meta( $eid, '_idn_ann_pinned', true ),
				'banner'    => (int) get_post_meta( $eid, '_idn_ann_banner', true ),
			);
		}
	}

	$categories = idnoveland_ann_get_categories();
	$list       = get_posts(
		array(
			'post_type'      => 'idn_announcement',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	?>
	<div class="wrap">
		<h1 style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
			<span>Pengumuman &amp; Changelog Idnoveland</span>
			<a href="<?php echo esc_url( idnoveland_ann_get_page_url() ); ?>" target="_blank" rel="noopener" class="page-title-action">Lihat Halaman Pengumuman &rarr;</a>
		</h1>

		<!-- Form Tambah / Edit Pengumuman -->
		<div style="background:#fff;border:1px solid #ccd0d4;border-radius:10px;padding:18px 20px;margin:16px 0 22px;max-width:860px;">
			<h2 style="margin-top:0;"><?php echo $editing ? 'Edit Pengumuman #' . intval( $editing['id'] ) : 'Buat Pengumuman Baru'; ?></h2>
			<form method="post">
				<?php wp_nonce_field( 'idn_ann_form_action', 'idn_ann_form_nonce' ); ?>
				<input type="hidden" name="ann_id" value="<?php echo $editing ? intval( $editing['id'] ) : 0; ?>">

				<table class="form-table" role="presentation" style="margin-top:0;">
					<tr>
						<th scope="row"><label for="ann_title">Judul Pengumuman *</label></th>
						<td><input type="text" id="ann_title" name="ann_title" class="large-text" required value="<?php echo esc_attr( $editing['title'] ?? '' ); ?>" placeholder="Contoh: Fitur Baru! Papan Request Novel & Forum Diskusi Per Chapter"></td>
					</tr>
					<tr>
						<th scope="row"><label for="ann_cat">Kategori &amp; Versi</label></th>
						<td style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
							<select id="ann_cat" name="ann_cat">
								<?php foreach ( $categories as $ckey => $cinfo ) : ?>
									<option value="<?php echo esc_attr( $ckey ); ?>" <?php selected( $editing['cat'] ?? 'feature', $ckey ); ?>>
										<?php echo esc_html( $cinfo['icon'] . ' ' . $cinfo['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<input type="text" name="ann_version" style="width:140px;" value="<?php echo esc_attr( $editing['version'] ?? '' ); ?>" placeholder="Versi (mis. v2.5)">
							<label style="margin-left:8px;">Kedaluwarsa (opsional): <input type="date" name="ann_expires" value="<?php echo esc_attr( $editing['expires'] ?? '' ); ?>"></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ann_content">Isi Pengumuman *</label></th>
						<td>
							<textarea id="ann_content" name="ann_content" rows="6" class="large-text" required placeholder="Tulis detail kabar atau daftar pembaruan fitur...&#10;Tips format:&#10;- Awali baris dengan tanda strip (- ) untuk membuat daftar poin&#10;- Gunakan **teks tebal** atau *miring*&#10;- Tautan https://... otomatis bisa diklik"><?php echo esc_textarea( $editing['content'] ?? '' ); ?></textarea>
							<p class="description">Mendukung daftar poin (awali baris dengan <code>- </code>), <code>**tebal**</code>, <code>*miring*</code>, dan tautan otomatis.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ann_image">Gambar Banner (opsional)</label></th>
						<td style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
							<input type="url" id="ann_image" name="ann_image" class="regular-text" value="<?php echo esc_attr( $editing['image'] ?? '' ); ?>" placeholder="https://...">
							<button type="button" id="idn-ann-pick-media" class="button">Pilih dari Media</button>
						</td>
					</tr>
					<tr>
						<th scope="row">Tombol Aksi / CTA (opsional)</th>
						<td style="display:flex;gap:8px;flex-wrap:wrap;">
							<input type="text" name="ann_cta_label" style="width:200px;" value="<?php echo esc_attr( $editing['cta_label'] ?? '' ); ?>" placeholder="Teks tombol (mis. Coba Sekarang)">
							<input type="url" name="ann_cta_url" class="regular-text" value="<?php echo esc_attr( $editing['cta_url'] ?? '' ); ?>" placeholder="URL tujuan (mis. https://idnoveland.my.id/request-novel/)">
						</td>
					</tr>
					<tr>
						<th scope="row">Opsi Tampilan</th>
						<td>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="ann_pinned" value="1" <?php checked( ! empty( $editing['pinned'] ) ); ?>>
								<strong>📌 Sematkan di paling atas</strong> pada halaman Pengumuman &amp; Laci Notifikasi
							</label>
							<label style="display:block;">
								<input type="checkbox" name="ann_banner" value="1" <?php checked( ! empty( $editing['banner'] ) ); ?>>
								<strong>📣 Tampilkan sebagai Spanduk Kilat di bawah Header</strong> (hanya 1 spanduk aktif dalam satu waktu)
							</label>
						</td>
					</tr>
				</table>

				<div style="display:flex;gap:10px;align-items:center;margin-top:8px;">
					<button type="submit" name="idn_ann_save" class="button button-primary button-large">
						<?php echo $editing ? 'Simpan Perubahan' : 'Terbitkan Pengumuman'; ?>
					</button>
					<?php if ( $editing ) : ?>
						<a href="<?php echo esc_url( $base_url ); ?>" class="button">Batal Edit</a>
					<?php endif; ?>
				</div>
			</form>
		</div>

		<!-- Tabel Daftar Pengumuman -->
		<h2>Daftar Pengumuman Terbit (<?php echo count( $list ); ?>)</h2>
		<table class="widefat striped" style="margin-top:10px;">
			<thead>
				<tr>
					<th>Judul &amp; Kategori</th>
					<th style="width:140px;">Status Tampil</th>
					<th style="width:150px;">Interaksi</th>
					<th style="width:140px;">Tanggal</th>
					<th style="width:230px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $list ) ) : ?>
					<tr><td colspan="5">Belum ada pengumuman. Buat pengumuman pertama Anda melalui formulir di atas!</td></tr>
				<?php else : ?>
					<?php
					foreach ( $list as $item ) :
						$aid      = $item->ID;
						$ckey     = get_post_meta( $aid, '_idn_ann_cat', true ) ?: 'news';
						$cinfo    = $categories[ $ckey ] ?? array( 'icon' => '📢', 'label' => 'Info' );
						$ver      = get_post_meta( $aid, '_idn_ann_version', true );
						$pinned   = (int) get_post_meta( $aid, '_idn_ann_pinned', true ) === 1;
						$banner   = (int) get_post_meta( $aid, '_idn_ann_banner', true ) === 1;
						$views    = (int) get_post_meta( $aid, '_idn_ann_views', true );
						$rcnts    = get_post_meta( $aid, '_idn_ann_react_counts', true );
						$tot_r    = is_array( $rcnts ) ? array_sum( $rcnts ) : 0;
						$expired  = idnoveland_ann_is_expired( $aid );
						?>
						<tr>
							<td>
								<strong><?php echo esc_html( $item->post_title ); ?></strong>
								<?php if ( $ver ) : ?>
									<code style="margin-left:6px;"><?php echo esc_html( $ver ); ?></code>
								<?php endif; ?>
								<div style="margin-top:4px;font-size:12px;color:#64748b;">
									<?php echo esc_html( $cinfo['icon'] . ' ' . $cinfo['label'] ); ?>
									<?php if ( $expired ) : ?>
										<span style="color:#dc2626;font-weight:700;margin-left:8px;">(Kedaluwarsa)</span>
									<?php endif; ?>
								</div>
							</td>
							<td>
								<?php if ( $pinned ) : ?><span style="display:inline-block;padding:2px 7px;border-radius:4px;background:#e0f2fe;color:#0369a1;font-size:11px;font-weight:700;margin-bottom:3px;">📌 Pin</span><?php endif; ?>
								<?php if ( $banner ) : ?><span style="display:inline-block;padding:2px 7px;border-radius:4px;background:#fef3c7;color:#92400e;font-size:11px;font-weight:700;">📣 Spanduk</span><?php endif; ?>
								<?php if ( ! $pinned && ! $banner ) : ?><span style="color:#94a3b8;font-size:12px;">Normal</span><?php endif; ?>
							</td>
							<td>
								👁️ <?php echo intval( $views ); ?> dilihat<br>
								🎉 <?php echo intval( $tot_r ); ?> reaksi
							</td>
							<td><?php echo esc_html( get_the_date( 'd M Y H:i', $item ) ); ?></td>
							<td>
								<a class="button button-small" href="<?php echo esc_url( add_query_arg( 'edit_id', $aid, $base_url ) ); ?>">Edit</a>
								<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'ann_act' => 'toggle_pin', 'aid' => $aid ), $base_url ), 'idn_ann_act_' . $aid ) ); ?>"><?php echo $pinned ? 'Unpin' : 'Pin'; ?></a>
								<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'ann_act' => 'toggle_banner', 'aid' => $aid ), $base_url ), 'idn_ann_act_' . $aid ) ); ?>"><?php echo $banner ? 'Matikan Spanduk' : 'Spanduk'; ?></a>
								<a class="button button-small" style="color:#b91c1c;" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'ann_act' => 'delete', 'aid' => $aid ), $base_url ), 'idn_ann_act_' . $aid ) ); ?>" onclick="return confirm('Hapus pengumuman ini?');">Hapus</a>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>

	<script>
	jQuery(function($){
		$('#idn-ann-pick-media').on('click', function(e){
			e.preventDefault();
			var frame = wp.media({
				title: 'Pilih Gambar Banner Pengumuman',
				button: { text: 'Gunakan Gambar Ini' },
				multiple: false
			});
			frame.on('select', function(){
				var att = frame.state().get('selection').first().toJSON();
				if (att && att.url) {
					$('#ann_image').val(att.url);
				}
			});
			frame.open();
		});
	});
	</script>
	<?php
}

/* ==========================================================================
   7. ENDPOINT AJAX RINGAN UNTUK SINKRONISASI LONCENG & SPANDUK (ANTI-CACHE)
   ========================================================================== */
add_action( 'wp_ajax_idn_ann_ping', 'idnoveland_ajax_ann_ping' );
add_action( 'wp_ajax_nopriv_idn_ann_ping', 'idnoveland_ajax_ann_ping' );
function idnoveland_ajax_ann_ping() {
	$recent_posts = get_posts(
		array(
			'post_type'      => 'idn_announcement',
			'post_status'    => 'publish',
			'posts_per_page' => 15,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	$recent_ids    = array();
	$active_banner = null;
	$cats          = idnoveland_ann_get_categories();

	foreach ( $recent_posts as $rp ) {
		if ( idnoveland_ann_is_expired( $rp->ID ) ) {
			continue;
		}
		$recent_ids[] = (int) $rp->ID;
		if ( ! $active_banner && (int) get_post_meta( $rp->ID, '_idn_ann_banner', true ) === 1 ) {
			$c_key         = (string) get_post_meta( $rp->ID, '_idn_ann_cat', true ) ?: 'news';
			$active_banner = array(
				'id'       => (int) $rp->ID,
				'title'    => $rp->post_title,
				'category' => $c_key,
				'catIcon'  => isset( $cats[ $c_key ] ) ? $cats[ $c_key ]['icon'] : '📢',
				'catLabel' => isset( $cats[ $c_key ] ) ? $cats[ $c_key ]['label'] : 'Info',
				'ctaLabel' => (string) get_post_meta( $rp->ID, '_idn_ann_cta_label', true ),
				'ctaUrl'   => (string) get_post_meta( $rp->ID, '_idn_ann_cta_url', true ),
				'shareUrl' => add_query_arg( 'lihat', (int) $rp->ID, idnoveland_ann_get_page_url() ),
			);
		}
	}

	wp_send_json_success(
		array(
			'recentIds' => $recent_ids,
			'banner'    => $active_banner,
		)
	);
}