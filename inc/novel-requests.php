<?php
/**
 * Idnoveland: Fitur Request Novel (Papan Permintaan Terjemahan Lengkap)
 * File: madara-child/inc/novel-requests.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. KONFIGURASI STATUS, BAHASA, GENRE & HELPER
   ========================================================================== */
function idnoveland_req_strlen( $str ) {
	return function_exists( 'mb_strlen' ) ? mb_strlen( $str ) : strlen( $str );
}

function idnoveland_req_substr( $str, $start, $len ) {
	return function_exists( 'mb_substr' ) ? mb_substr( $str, $start, $len ) : substr( $str, $start, $len );
}

function idnoveland_req_get_statuses() {
	return array(
		'pending'     => array( 'label' => 'Menunggu', 'icon' => '⏳' ),
		'reviewing'   => array( 'label' => 'Dipertimbangkan', 'icon' => '🔍' ),
		'approved'    => array( 'label' => 'Diterima', 'icon' => '✅' ),
		'translating' => array( 'label' => 'Diterjemahkan', 'icon' => '🚀' ),
		'completed'   => array( 'label' => 'Sudah Rilis', 'icon' => '🎉' ),
		'rejected'    => array( 'label' => 'Ditolak', 'icon' => '❌' ),
	);
}

function idnoveland_req_get_origins() {
	return array(
		'jp'    => array( 'label' => 'Jepang (JP)', 'short' => 'JP' ),
		'kr'    => array( 'label' => 'Korea (KR)', 'short' => 'KR' ),
		'cn'    => array( 'label' => 'China (CN)', 'short' => 'CN' ),
		'en'    => array( 'label' => 'Inggris (EN)', 'short' => 'EN' ),
		'other' => array( 'label' => 'Lainnya', 'short' => 'Lain' ),
	);
}

function idnoveland_req_get_genre_choices() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'wp-manga-genre',
			'hide_empty' => false,
			'number'     => 24,
			'orderby'    => 'count',
			'order'      => 'DESC',
		)
	);
	if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
		return wp_list_pluck( $terms, 'name' );
	}
	return array(
		'Action', 'Adventure', 'Fantasy', 'Romance', 'Isekai', 'Academy',
		'Comedy', 'Drama', 'Mystery', 'Sci-Fi', 'Slice of Life', 'Martial Arts',
		'Psychological', 'Harem', 'Supernatural', 'Tragedy',
	);
}

function idnoveland_req_get_settings() {
	$defaults = array(
		'allow_guest'       => 0, // 0 = wajib login, 1 = tamu boleh (1x / 7 hari)
		'weekly_limit'      => 3, // batas request per 7 hari untuk user biasa
		'require_approval'  => 0, // 0 = langsung tampil di papan, 1 = butuh persetujuan admin
	);
	$saved = get_option( 'idn_novel_req_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

function idnoveland_req_get_page_url() {
	$page_id = (int) get_option( 'idn_request_page_id', 0 );
	if ( $page_id > 0 && get_post_status( $page_id ) === 'publish' ) {
		return get_permalink( $page_id );
	}
	$page = get_page_by_path( 'request-novel' );
	if ( $page && $page->post_status === 'publish' ) {
		return get_permalink( $page->ID );
	}
	return home_url( '/request-novel/' );
}

function idnoveland_req_is_request_page() {
	if ( is_page( 'request-novel' ) ) {
		return true;
	}
	$page_id = (int) get_option( 'idn_request_page_id', 0 );
	if ( $page_id > 0 && is_page( $page_id ) ) {
		return true;
	}
	global $post;
	if ( $post && is_singular() && has_shortcode( (string) $post->post_content, 'idn_request_novel' ) ) {
		return true;
	}
	return false;
}

/* ==========================================================================
   2. DAFTARKAN CPT PENYIMPANAN & BUAT HALAMAN /request-novel/ OTOMATIS
   ========================================================================== */
add_action( 'init', 'idnoveland_req_register_cpt_and_page', 12 );
function idnoveland_req_register_cpt_and_page() {
	register_post_type(
		'idn_novel_request',
		array(
			'labels'          => array(
				'name'          => 'Request Novel',
				'singular_name' => 'Request Novel',
			),
			'public'          => false,
			'show_ui'         => false,
			'capability_type' => 'post',
			'supports'        => array( 'title', 'editor', 'author' ),
		)
	);

	// Buat halaman WordPress "Request Novel" otomatis satu kali jika belum ada
	$saved_id = (int) get_option( 'idn_request_page_id', 0 );
	if ( $saved_id > 0 && get_post_status( $saved_id ) === 'publish' ) {
		return;
	}

	$existing = get_page_by_path( 'request-novel' );
	if ( $existing && $existing->post_status !== 'trash' ) {
		update_option( 'idn_request_page_id', (int) $existing->ID );
		return;
	}

	if ( ! get_transient( 'idn_req_page_init_lock' ) ) {
		set_transient( 'idn_req_page_init_lock', 1, 5 * MINUTE_IN_SECONDS );
		$new_id = wp_insert_post(
			array(
				'post_title'   => 'Request Novel',
				'post_name'    => 'request-novel',
				'post_content' => '[idn_request_novel]',
				'post_status'  => 'publish',
				'post_type'    => 'page',
				'comment_status' => 'closed',
			)
		);
		if ( $new_id && ! is_wp_error( $new_id ) ) {
			update_option( 'idn_request_page_id', (int) $new_id );
		}
	}
}

add_filter( 'body_class', 'idnoveland_req_body_class' );
function idnoveland_req_body_class( $classes ) {
	if ( idnoveland_req_is_request_page() ) {
		$classes[] = 'idn-request-page';
	}
	return $classes;
}

/* ==========================================================================
   3. SHORTCODE [idn_request_novel] & PEMUATAN ASET CSS/JS
   ========================================================================== */
add_shortcode( 'idn_request_novel', 'idnoveland_req_render_shortcode' );
function idnoveland_req_render_shortcode() {
	idnoveland_req_enqueue_assets( true );
	return '<div id="idn-req-app" class="idn-req-app"><div class="idn-req-skeleton">Memuat Papan Request Novel...</div></div>';
}

add_action( 'wp_enqueue_scripts', 'idnoveland_req_enqueue_assets', 106 );
function idnoveland_req_enqueue_assets( $force = false ) {
	if ( ! $force && ! idnoveland_req_is_request_page() ) {
		return;
	}
	if ( wp_script_is( 'idn-novel-requests', 'enqueued' ) ) {
		return;
	}

	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	$css_path = $dir . '/assets/css/novel-requests.css';
	$js_path  = $dir . '/assets/js/novel-requests.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style(
			'idn-novel-requests',
			$uri . '/assets/css/novel-requests.css',
			array( 'idnoveland-child-style' ),
			filemtime( $css_path )
		);
	}

	if ( file_exists( $js_path ) ) {
		wp_enqueue_script(
			'idn-novel-requests',
			$uri . '/assets/js/novel-requests.js',
			array(),
			filemtime( $js_path ),
			true
		);

		$settings = idnoveland_req_get_settings();
		wp_localize_script(
			'idn-novel-requests',
			'IDN_REQ_CFG',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'isLoggedIn'      => is_user_logged_in(),
				'isAdmin'         => current_user_can( 'edit_posts' ),
				'currentUserId'   => get_current_user_id(),
				'allowGuest'      => (bool) $settings['allow_guest'],
				'weeklyLimit'     => (int) $settings['weekly_limit'],
				'requireApproval' => (bool) $settings['require_approval'],
				'statuses'        => idnoveland_req_get_statuses(),
				'origins'         => idnoveland_req_get_origins(),
				'genres'          => idnoveland_req_get_genre_choices(),
				'loginUrl'        => wp_login_url( idnoveland_req_get_page_url() ),
				'adminManageUrl'  => admin_url( 'edit.php?post_type=wp-manga&page=idnoveland-novel-requests' ),
			)
		);
	}
}

/* ==========================================================================
   4. IDENTITAS VOTER, PENYUSUNAN DATA KARTU & HITUNG KUOTA
   ========================================================================== */
function idnoveland_req_ip_hash() {
	$ip = '';
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
		$ip    = trim( $parts[0] );
	} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}
	return hash( 'sha256', wp_salt( 'auth' ) . '|idn_req|' . $ip );
}

function idnoveland_req_voter_key() {
	if ( is_user_logged_in() ) {
		return 'u_' . get_current_user_id();
	}
	$tok = isset( $_POST['visitor_token'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor_token'] ) ) : '';
	if ( strlen( $tok ) >= 12 ) {
		return 't_' . substr( hash( 'sha256', $tok ), 0, 24 );
	}
	return 'g_' . substr( idnoveland_req_ip_hash(), 0, 24 );
}

function idnoveland_req_relative_time( $gmt ) {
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

function idnoveland_req_get_user_rank_badge( $uid ) {
	if ( $uid <= 0 ) {
		return array( 'label' => 'Tamu', 'class' => 'is-guest' );
	}
	if ( user_can( $uid, 'manage_options' ) ) {
		return array( 'label' => 'Admin', 'class' => 'is-admin' );
	}
	if ( user_can( $uid, 'edit_posts' ) ) {
		return array( 'label' => 'Penerjemah', 'class' => 'is-translator' );
	}
	$cnt = (int) get_comments(
		array(
			'user_id' => $uid,
			'status'  => 'approve',
			'count'   => true,
		)
	);
	if ( $cnt >= 150 ) {
		return array( 'label' => '👑 Sesepuh Forum', 'class' => 'is-rank' );
	} elseif ( $cnt >= 50 ) {
		return array( 'label' => '⭐ Pengulas Andal', 'class' => 'is-rank' );
	} elseif ( $cnt >= 20 ) {
		return array( 'label' => '💬 Komentator Setia', 'class' => 'is-rank' );
	} elseif ( $cnt >= 5 ) {
		return array( 'label' => '📖 Pembaca Aktif', 'class' => 'is-rank' );
	}
	return array( 'label' => '🌱 Pembaca Baru', 'class' => 'is-rank' );
}

function idnoveland_req_serialize( $post, $voter_key = '' ) {
	$pid        = (int) $post->ID;
	$uid        = (int) $post->post_author;
	$alt_title  = (string) get_post_meta( $pid, '_idn_req_alt_title', true );
	$origin     = (string) get_post_meta( $pid, '_idn_req_origin', true );
	$genres     = get_post_meta( $pid, '_idn_req_genres', true );
	$source_url = (string) get_post_meta( $pid, '_idn_req_source_url', true );
	$status     = (string) get_post_meta( $pid, '_idn_req_status', true );
	$admin_note = (string) get_post_meta( $pid, '_idn_req_admin_note', true );
	$novel_id   = (int) get_post_meta( $pid, '_idn_req_novel_id', true );
	$novel_url  = (string) get_post_meta( $pid, '_idn_req_novel_url', true );
	$guest_name = (string) get_post_meta( $pid, '_idn_req_guest_name', true );
	$votes      = (int) get_post_meta( $pid, '_idn_req_votes', true );
	$voters     = get_post_meta( $pid, '_idn_req_voters', true );

	if ( ! is_array( $genres ) ) {
		$genres = array();
	}
	if ( ! is_array( $voters ) ) {
		$voters = array();
	}
	if ( $status === '' ) {
		$status = 'pending';
	}
	if ( $origin === '' ) {
		$origin = 'jp';
	}
	if ( $novel_id > 0 && $novel_url === '' && get_post_status( $novel_id ) === 'publish' ) {
		$novel_url = get_permalink( $novel_id );
	}

	$author_name = $guest_name ? $guest_name : 'Pembaca';
	$avatar_url  = get_avatar_url( 0, array( 'size' => 64 ) );
	if ( $uid > 0 ) {
		$u = get_userdata( $uid );
		if ( $u ) {
			$author_name = $u->display_name;
			$avatar_url  = get_avatar_url( $uid, array( 'size' => 64 ) );
		}
	}

	$can_delete = current_user_can( 'edit_posts' ) || ( is_user_logged_in() && $uid > 0 && $uid === get_current_user_id() && $status === 'pending' );

	return array(
		'id'         => $pid,
		'title'      => $post->post_title,
		'altTitle'   => $alt_title,
		'origin'     => $origin,
		'genres'     => array_values( $genres ),
		'sourceUrl'  => $source_url,
		'reason'     => $post->post_content,
		'status'     => $status,
		'adminNote'  => $admin_note,
		'novelUrl'   => $novel_url,
		'author'     => $author_name,
		'avatar'     => $avatar_url,
		'badge'      => idnoveland_req_get_user_rank_badge( $uid ),
		'timeAgo'    => idnoveland_req_relative_time( $post->post_date_gmt ),
		'votes'      => max( 0, $votes ),
		'myVote'     => $voter_key && ! empty( $voters[ $voter_key ] ),
		'canDelete'  => $can_delete,
	);
}

/* ==========================================================================
   5. ENDPOINT AJAX: AMBIL DAFTAR, CEK DUPLIKAT, KIRIM, VOTE & HAPUS
   ========================================================================== */
add_action( 'wp_ajax_idn_req_fetch', 'idnoveland_ajax_req_fetch' );
add_action( 'wp_ajax_nopriv_idn_req_fetch', 'idnoveland_ajax_req_fetch' );
function idnoveland_ajax_req_fetch() {
	$status    = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'all';
	$origin    = isset( $_POST['origin'] ) ? sanitize_key( wp_unslash( $_POST['origin'] ) ) : 'all';
	$sort      = isset( $_POST['sort'] ) ? sanitize_key( wp_unslash( $_POST['sort'] ) ) : 'votes';
	$keyword   = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
	$page      = max( 1, isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1 );
	$per_page  = 12;
	$voter_key = idnoveland_req_voter_key();

	$all_posts = get_posts(
		array(
			'post_type'      => 'idn_novel_request',
			'post_status'    => 'publish',
			'posts_per_page' => 250,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);

	$counts = array(
		'all'         => 0,
		'pending'     => 0,
		'reviewing'   => 0,
		'approved'    => 0,
		'translating' => 0,
		'completed'   => 0,
		'rejected'    => 0,
		'totalVotes'  => 0,
	);

	$serialized = array();
	$kw_lower   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $keyword ) : strtolower( $keyword );

	foreach ( $all_posts as $p ) {
		$item = idnoveland_req_serialize( $p, $voter_key );
		$counts['all']++;
		$counts['totalVotes'] += $item['votes'];
		if ( isset( $counts[ $item['status'] ] ) ) {
			$counts[ $item['status'] ]++;
		}

		if ( $status !== 'all' && $item['status'] !== $status ) {
			continue;
		}
		if ( $origin !== 'all' && $item['origin'] !== $origin ) {
			continue;
		}
		if ( $kw_lower !== '' ) {
			$hay = $item['title'] . ' ' . $item['altTitle'] . ' ' . implode( ' ', $item['genres'] ) . ' ' . $item['reason'];
			$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay ) : strtolower( $hay );
			if ( strpos( $hay, $kw_lower ) === false ) {
				continue;
			}
		}

		$serialized[] = $item;
	}

	usort(
		$serialized,
		function ( $a, $b ) use ( $sort ) {
			if ( $sort === 'votes' ) {
				if ( $a['votes'] !== $b['votes'] ) {
					return $b['votes'] <=> $a['votes'];
				}
				return $b['id'] <=> $a['id'];
			}
			if ( $sort === 'oldest' ) {
				return $a['id'] <=> $b['id'];
			}
			return $b['id'] <=> $a['id']; // newest
		}
	);

	$total       = count( $serialized );
	$offset      = ( $page - 1 ) * $per_page;
	$paged_items = array_slice( $serialized, $offset, $per_page );
	$has_more    = ( $offset + $per_page ) < $total;

	wp_send_json_success(
		array(
			'items'   => $paged_items,
			'hasMore' => $has_more,
			'total'   => $total,
			'counts'  => $counts,
		)
	);
}

add_action( 'wp_ajax_idn_req_check_dup', 'idnoveland_ajax_req_check_dup' );
add_action( 'wp_ajax_nopriv_idn_req_check_dup', 'idnoveland_ajax_req_check_dup' );
function idnoveland_ajax_req_check_dup() {
	$q = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
	if ( idnoveland_req_strlen( $q ) < 3 ) {
		wp_send_json_success( array( 'novels' => array(), 'requests' => array() ) );
	}

	// 1. Cek apakah novel sudah ada di katalog Idnoveland
	$novels_q = new WP_Query(
		array(
			'post_type'      => 'wp-manga',
			'post_status'    => 'publish',
			'posts_per_page' => 3,
			's'              => $q,
		)
	);
	$novels = array();
	foreach ( $novels_q->posts as $np ) {
		$novels[] = array(
			'title' => get_the_title( $np->ID ),
			'url'   => get_permalink( $np->ID ),
			'cover' => get_the_post_thumbnail_url( $np->ID, 'thumbnail' ) ?: '',
		);
	}

	// 2. Cek apakah judul sudah pernah di-request sebelumnya
	$req_q = new WP_Query(
		array(
			'post_type'      => 'idn_novel_request',
			'post_status'    => 'publish',
			'posts_per_page' => 3,
			's'              => $q,
		)
	);
	$requests = array();
	foreach ( $req_q->posts as $rp ) {
		$requests[] = array(
			'id'     => $rp->ID,
			'title'  => $rp->post_title,
			'votes'  => (int) get_post_meta( $rp->ID, '_idn_req_votes', true ),
			'status' => (string) get_post_meta( $rp->ID, '_idn_req_status', true ) ?: 'pending',
		);
	}

	wp_send_json_success(
		array(
			'novels'   => $novels,
			'requests' => $requests,
		)
	);
}

add_action( 'wp_ajax_idn_req_submit', 'idnoveland_ajax_req_submit' );
add_action( 'wp_ajax_nopriv_idn_req_submit', 'idnoveland_ajax_req_submit' );
function idnoveland_ajax_req_submit() {
	// Honeypot anti-bot
	if ( ! empty( $_POST['hp_check'] ) ) {
		wp_send_json_error( array( 'message' => 'Permintaan tidak valid.' ), 400 );
	}

	$settings     = idnoveland_req_get_settings();
	$is_logged_in = is_user_logged_in();
	$is_staff     = current_user_can( 'edit_posts' );
	$voter_key    = idnoveland_req_voter_key();

	if ( ! $is_logged_in && empty( $settings['allow_guest'] ) ) {
		wp_send_json_error(
			array(
				'code'    => 'login_required',
				'message' => 'Silakan masuk atau daftar akun gratis terlebih dahulu untuk mengajukan request novel.',
			),
			401
		);
	}

	$title      = isset( $_POST['title'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['title'] ) ) ) : '';
	$alt_title  = isset( $_POST['alt_title'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['alt_title'] ) ) ) : '';
	$origin     = isset( $_POST['origin'] ) ? sanitize_key( wp_unslash( $_POST['origin'] ) ) : 'jp';
	$source_url = isset( $_POST['source_url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['source_url'] ) ) ) : '';
	$reason     = isset( $_POST['reason'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) ) : '';
	$raw_genres = isset( $_POST['genres'] ) ? wp_unslash( $_POST['genres'] ) : '';
	$guest_name = isset( $_POST['guest_name'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['guest_name'] ) ) ) : '';

	if ( idnoveland_req_strlen( $title ) < 3 || idnoveland_req_strlen( $title ) > 140 ) {
		wp_send_json_error( array( 'message' => 'Judul novel harus antara 3 hingga 140 karakter.' ), 400 );
	}

	if ( idnoveland_req_strlen( $reason ) < 10 || idnoveland_req_strlen( $reason ) > 1200 ) {
		wp_send_json_error( array( 'message' => 'Tulis alasan atau sinopsis singkat (minimal 10 karakter, maks. 1.200 karakter).' ), 400 );
	}

	if ( ! $is_logged_in && ( idnoveland_req_strlen( $guest_name ) < 2 || idnoveland_req_strlen( $guest_name ) > 40 ) ) {
		wp_send_json_error( array( 'message' => 'Masukkan nama tampilan Anda (2–40 karakter).' ), 400 );
	}

	if ( $source_url !== '' && ! preg_match( '/^https?:\/\/.+/i', $source_url ) ) {
		wp_send_json_error( array( 'message' => 'Tautan sumber/raw harus diawali dengan https:// atau http://' ), 400 );
	}

	$valid_origins = array_keys( idnoveland_req_get_origins() );
	if ( ! in_array( $origin, $valid_origins, true ) ) {
		$origin = 'other';
	}

	// Cek duplikat judul persis
	$existing_exact = get_posts(
		array(
			'post_type'      => 'idn_novel_request',
			'post_status'    => array( 'publish', 'pending' ),
			'title'          => $title,
			'posts_per_page' => 1,
		)
	);
	if ( ! empty( $existing_exact ) ) {
		wp_send_json_error( array( 'message' => 'Judul novel tersebut sudah ada di daftar request. Silakan klik tombol Dukung (▲) pada kartu yang tersedia.' ), 409 );
	}

	// Cek kuota anti-spam mingguan (kecuali Admin/Penerjemah)
	if ( ! $is_staff ) {
		if ( $is_logged_in ) {
			$limit = max( 1, (int) $settings['weekly_limit'] );
			$recent_user = get_posts(
				array(
					'post_type'      => 'idn_novel_request',
					'post_status'    => array( 'publish', 'pending' ),
					'author'         => get_current_user_id(),
					'posts_per_page' => $limit,
					'date_query'     => array( array( 'after' => '7 days ago' ) ),
					'fields'         => 'ids',
				)
			);
			if ( count( $recent_user ) >= $limit ) {
				wp_send_json_error( array( 'message' => 'Anda sudah mencapai batas ' . $limit . ' request dalam 7 hari terakhir. Anda tetap bisa mendukung request pembaca lain!' ), 429 );
			}
		} else {
			$ip_hash     = idnoveland_req_ip_hash();
			$guest_guard = 'idn_req_glim_' . substr( $ip_hash, 0, 20 );
			if ( get_transient( $guest_guard ) ) {
				wp_send_json_error( array( 'message' => 'Pengunjung tamu dibatasi 1 request per 7 hari. Daftar akun gratis untuk kuota lebih besar!' ), 429 );
			}
		}
	}

	// Parse genres (maksimal 5)
	$genres = array();
	if ( is_string( $raw_genres ) && $raw_genres !== '' ) {
		$decoded = json_decode( $raw_genres, true );
		if ( is_array( $decoded ) ) {
			foreach ( array_slice( $decoded, 0, 5 ) as $g ) {
				$clean = sanitize_text_field( (string) $g );
				if ( $clean !== '' ) {
					$genres[] = $clean;
				}
			}
		}
	}

	$post_status = ( ! empty( $settings['require_approval'] ) && ! $is_staff ) ? 'pending' : 'publish';

	$post_id = wp_insert_post(
		array(
			'post_type'    => 'idn_novel_request',
			'post_status'  => $post_status,
			'post_title'   => $title,
			'post_content' => $reason,
			'post_author'  => $is_logged_in ? get_current_user_id() : 0,
		)
	);

	if ( ! $post_id || is_wp_error( $post_id ) ) {
		wp_send_json_error( array( 'message' => 'Gagal menyimpan request. Silakan coba lagi.' ), 500 );
	}

	update_post_meta( $post_id, '_idn_req_alt_title', $alt_title );
	update_post_meta( $post_id, '_idn_req_origin', $origin );
	update_post_meta( $post_id, '_idn_req_genres', $genres );
	update_post_meta( $post_id, '_idn_req_source_url', $source_url );
	update_post_meta( $post_id, '_idn_req_status', 'pending' );
	update_post_meta( $post_id, '_idn_req_votes', 1 );
	update_post_meta( $post_id, '_idn_req_voters', array( $voter_key => 1 ) );

	if ( ! $is_logged_in ) {
		$ip_hash = idnoveland_req_ip_hash();
		update_post_meta( $post_id, '_idn_req_guest_name', $guest_name );
		update_post_meta( $post_id, '_idn_req_ip_hash', $ip_hash );
		set_transient( 'idn_req_glim_' . substr( $ip_hash, 0, 20 ), 1, 7 * DAY_IN_SECONDS );
	}

	$msg = ( $post_status === 'pending' )
		? 'Request novel Anda berhasil dikirim dan menunggu persetujuan moderator untuk tampil di papan.'
		: 'Request novel berhasil ditambahkan! Pembaca lain sekarang bisa ikut mendukung judul ini.';

	wp_send_json_success(
		array(
			'message'  => $msg,
			'postStat' => $post_status,
			'item'     => idnoveland_req_serialize( get_post( $post_id ), $voter_key ),
		)
	);
}

add_action( 'wp_ajax_idn_req_vote', 'idnoveland_ajax_req_vote' );
add_action( 'wp_ajax_nopriv_idn_req_vote', 'idnoveland_ajax_req_vote' );
function idnoveland_ajax_req_vote() {
	$req_id    = isset( $_POST['req_id'] ) ? absint( $_POST['req_id'] ) : 0;
	$voter_key = idnoveland_req_voter_key();

	if ( ! $req_id || get_post_type( $req_id ) !== 'idn_novel_request' ) {
		wp_send_json_error( array( 'message' => 'Request tidak ditemukan.' ), 404 );
	}

	$voters = get_post_meta( $req_id, '_idn_req_voters', true );
	if ( ! is_array( $voters ) ) {
		$voters = array();
	}

	if ( ! empty( $voters[ $voter_key ] ) ) {
		unset( $voters[ $voter_key ] );
		$my_vote = false;
	} else {
		$voters[ $voter_key ] = 1;
		$my_vote              = true;
	}

	$votes = count( $voters );
	update_post_meta( $req_id, '_idn_req_voters', $voters );
	update_post_meta( $req_id, '_idn_req_votes', $votes );

	wp_send_json_success(
		array(
			'votes'  => $votes,
			'myVote' => $my_vote,
		)
	);
}

add_action( 'wp_ajax_idn_req_delete', 'idnoveland_ajax_req_delete' );
function idnoveland_ajax_req_delete() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
	$req_id = isset( $_POST['req_id'] ) ? absint( $_POST['req_id'] ) : 0;
	$post   = $req_id ? get_post( $req_id ) : null;

	if ( ! $post || $post->post_type !== 'idn_novel_request' ) {
		wp_send_json_error( array( 'message' => 'Request tidak ditemukan.' ), 404 );
	}

	$status   = (string) get_post_meta( $req_id, '_idn_req_status', true ) ?: 'pending';
	$is_owner = ( (int) $post->post_author === get_current_user_id() && $status === 'pending' );
	if ( ! current_user_can( 'edit_posts' ) && ! $is_owner ) {
		wp_send_json_error( array( 'message' => 'Anda tidak berhak menghapus request ini.' ), 403 );
	}

	wp_trash_post( $req_id );
	wp_send_json_success( array( 'deleted' => true ) );
}

/* ==========================================================================
   6. SUNTIK MENU "REQUEST" KE HEADER PC & TAB BAR BAWAH HP OTOMATIS
   ========================================================================== */
add_action( 'wp_head', 'idnoveland_req_global_nav_css', 100 );
function idnoveland_req_global_nav_css() {
	?>
	<style id="idn-req-nav-css">
		/* Menyesuaikan Bottom Tab Bar HP menjadi 5 tab rapi */
		.idn-app-tabbar.idn-tabbar-5 {
			grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
		}
		.idn-app-tabbar.idn-tabbar-5 .idn-tabbar-item {
			font-size: 10.5px !important;
			gap: 2px !important;
		}
	</style>
	<?php
}

add_action( 'wp_footer', 'idnoveland_req_inject_nav_links', 108 );
function idnoveland_req_inject_nav_links() {
	$req_url = idnoveland_req_get_page_url();
	$is_req  = idnoveland_req_is_request_page();
	?>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		var reqUrl = <?php echo wp_json_encode( $req_url ); ?>;
		var isReq = <?php echo $is_req ? 'true' : 'false'; ?>;

		// 1. Tambah menu "Request" di Header PC (.idn-app-nav)
		var pcNav = document.querySelector('#idn-app-header .idn-app-nav');
		if (pcNav && !pcNav.querySelector('[data-idn-req-link="1"]')) {
			var a = document.createElement('a');
			a.href = reqUrl;
			a.dataset.idnReqLink = '1';
			a.className = 'idn-app-nav__link' + (isReq ? ' is-active' : '');
			a.textContent = 'Request';
			pcNav.appendChild(a);
		}

		// 2. Tambah tab "Request" di Mobile Bottom Tab Bar (#idn-app-tabbar)
		var tabBar = document.getElementById('idn-app-tabbar');
		if (tabBar && !tabBar.querySelector('[data-idn-req-tab="1"]')) {
			var tab = document.createElement('a');
			tab.href = reqUrl;
			tab.dataset.idnReqTab = '1';
			tab.className = 'idn-tabbar-item' + (isReq ? ' is-active' : '');
			tab.innerHTML =
				'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
					'<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>' +
				'</svg>' +
				'<span>Request</span>';
			var lastItem = tabBar.lastElementChild;
			if (lastItem) {
				tabBar.insertBefore(tab, lastItem);
			} else {
				tabBar.appendChild(tab);
			}
			tabBar.classList.add('idn-tabbar-5');
		}
	});
	</script>
	<?php
}

/* ==========================================================================
   7. DASHBOARD MANAJEMEN DI WP ADMIN -> NOVEL -> REQUEST NOVEL
   ========================================================================== */
add_action( 'admin_menu', 'idnoveland_req_admin_menu' );
function idnoveland_req_admin_menu() {
	$pending_cnt = count(
		get_posts(
			array(
				'post_type'      => 'idn_novel_request',
				'post_status'    => array( 'publish', 'pending' ),
				'posts_per_page' => 99,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'   => '_idn_req_status',
						'value' => 'pending',
					),
				),
			)
		)
	);
	$badge = $pending_cnt > 0
		? ' <span class="awaiting-mod count-' . intval( $pending_cnt ) . '"><span class="pending-count">' . intval( $pending_cnt ) . '</span></span>'
		: '';

	add_submenu_page(
		'edit.php?post_type=wp-manga',
		'Request Novel Pembaca',
		'Request Novel' . $badge,
		'edit_posts',
		'idnoveland-novel-requests',
		'idnoveland_req_render_admin_page'
	);
}

function idnoveland_req_render_admin_page() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( 'Akses ditolak.' );
	}

	// A. Simpan Pengaturan Request Novel
	if ( isset( $_POST['idn_req_save_settings'] ) && check_admin_referer( 'idn_req_settings_action', 'idn_req_settings_nonce' ) ) {
		$new_set = array(
			'allow_guest'      => ! empty( $_POST['allow_guest'] ) ? 1 : 0,
			'weekly_limit'     => max( 1, min( 20, absint( $_POST['weekly_limit'] ?? 3 ) ) ),
			'require_approval' => ! empty( $_POST['require_approval'] ) ? 1 : 0,
		);
		update_option( 'idn_novel_req_settings', $new_set );
		echo '<div class="updated notice is-dismissible"><p>Pengaturan Request Novel berhasil disimpan.</p></div>';
	}

	// B. Simpan Perubahan Per Request (Status, Catatan Admin, Tautan Novel, Approve/Trash)
	if ( isset( $_POST['idn_req_update_item'] ) && check_admin_referer( 'idn_req_item_action', 'idn_req_item_nonce' ) ) {
		$rid        = absint( $_POST['req_id'] ?? 0 );
		$new_status = sanitize_key( wp_unslash( $_POST['req_status'] ?? 'pending' ) );
		$admin_note = sanitize_textarea_field( wp_unslash( $_POST['admin_note'] ?? '' ) );
		$novel_id   = absint( $_POST['novel_id'] ?? 0 );
		$novel_url  = esc_url_raw( trim( wp_unslash( $_POST['novel_url'] ?? '' ) ) );

		if ( $rid > 0 && get_post_type( $rid ) === 'idn_novel_request' ) {
			if ( isset( $_POST['do_trash'] ) ) {
				wp_trash_post( $rid );
				echo '<div class="updated notice is-dismissible"><p>Request dipindahkan ke sampah.</p></div>';
			} else {
				$valid_statuses = array_keys( idnoveland_req_get_statuses() );
				if ( ! in_array( $new_status, $valid_statuses, true ) ) {
					$new_status = 'pending';
				}
				update_post_meta( $rid, '_idn_req_status', $new_status );
				update_post_meta( $rid, '_idn_req_admin_note', $admin_note );
				update_post_meta( $rid, '_idn_req_novel_id', $novel_id );
				if ( $novel_id > 0 && $novel_url === '' ) {
					$novel_url = get_permalink( $novel_id );
				}
				update_post_meta( $rid, '_idn_req_novel_url', $novel_url );

				if ( isset( $_POST['do_publish'] ) && get_post_status( $rid ) !== 'publish' ) {
					wp_update_post( array( 'ID' => $rid, 'post_status' => 'publish' ) );
				}
				echo '<div class="updated notice is-dismissible"><p>Request berhasil diperbarui.</p></div>';
			}
		}
	}

	$settings    = idnoveland_req_get_settings();
	$statuses    = idnoveland_req_get_statuses();
	$origins     = idnoveland_req_get_origins();
	$filter_stat = isset( $_GET['req_status'] ) ? sanitize_key( wp_unslash( $_GET['req_status'] ) ) : 'all';
	$base_url    = admin_url( 'edit.php?post_type=wp-manga&page=idnoveland-novel-requests' );

	$query_args = array(
		'post_type'      => 'idn_novel_request',
		'post_status'    => array( 'publish', 'pending' ),
		'posts_per_page' => 100,
		'meta_key'       => '_idn_req_votes',
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC',
	);
	if ( $filter_stat !== 'all' && isset( $statuses[ $filter_stat ] ) ) {
		$query_args['meta_query'] = array(
			array(
				'key'   => '_idn_req_status',
				'value' => $filter_stat,
			),
		);
	}
	$items = get_posts( $query_args );

	// Daftar novel di Idnoveland untuk dropdown tautan cepat
	$catalog_novels = get_posts(
		array(
			'post_type'      => 'wp-manga',
			'post_status'    => 'publish',
			'posts_per_page' => 200,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	?>
	<div class="wrap">
		<h1 style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
			<span>Papan Request Novel Pembaca</span>
			<a href="<?php echo esc_url( idnoveland_req_get_page_url() ); ?>" target="_blank" rel="noopener" class="page-title-action">Lihat Halaman Publik &rarr;</a>
		</h1>

		<!-- Kotak Pengaturan Ringkas -->
		<form method="post" style="background:#fff;border:1px solid #ccd0d4;border-radius:8px;padding:14px 16px;margin:14px 0 18px;display:flex;flex-wrap:wrap;align-items:center;gap:18px;">
			<?php wp_nonce_field( 'idn_req_settings_action', 'idn_req_settings_nonce' ); ?>
			<label style="display:inline-flex;align-items:center;gap:6px;">
				<input type="checkbox" name="allow_guest" value="1" <?php checked( ! empty( $settings['allow_guest'] ) ); ?>>
				<strong>Izinkan Tamu tanpa login</strong> (dibatasi 1 request / 7 hari)
			</label>
			<label style="display:inline-flex;align-items:center;gap:6px;">
				<strong>Batas Akun User:</strong>
				<input type="number" name="weekly_limit" min="1" max="20" value="<?php echo intval( $settings['weekly_limit'] ); ?>" style="width:60px;"> request / 7 hari
			</label>
			<label style="display:inline-flex;align-items:center;gap:6px;">
				<input type="checkbox" name="require_approval" value="1" <?php checked( ! empty( $settings['require_approval'] ) ); ?>>
				<strong>Moderasi dulu</strong> sebelum tampil di papan publik
			</label>
			<button type="submit" name="idn_req_save_settings" class="button button-primary">Simpan Pengaturan</button>
		</form>

		<!-- Tab Filter Status -->
		<ul class="subsubsub" style="margin-bottom:12px;">
			<li><a href="<?php echo esc_url( $base_url ); ?>" class="<?php echo $filter_stat === 'all' ? 'current' : ''; ?>">Semua</a> | </li>
			<?php
			$idx = 0;
			$tot = count( $statuses );
			foreach ( $statuses as $skey => $sinfo ) :
				$idx++;
				?>
				<li>
					<a href="<?php echo esc_url( add_query_arg( 'req_status', $skey, $base_url ) ); ?>" class="<?php echo $filter_stat === $skey ? 'current' : ''; ?>">
						<?php echo esc_html( $sinfo['icon'] . ' ' . $sinfo['label'] ); ?>
					</a><?php echo $idx < $tot ? ' | ' : ''; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<table class="widefat striped" style="margin-top:8px;">
			<thead>
				<tr>
					<th style="width:70px;">Dukungan</th>
					<th>Judul &amp; Detail Request</th>
					<th style="width:160px;">Pengusul</th>
					<th style="width:360px;">Status, Catatan Penerjemah &amp; Tautan Novel</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $items ) ) : ?>
					<tr><td colspan="4">Belum ada request novel pada kategori ini.</td></tr>
				<?php else : ?>
					<?php
					foreach ( $items as $p ) :
						$rid        = $p->ID;
						$votes      = (int) get_post_meta( $rid, '_idn_req_votes', true );
						$alt        = (string) get_post_meta( $rid, '_idn_req_alt_title', true );
						$orig       = (string) get_post_meta( $rid, '_idn_req_origin', true );
						$genres     = get_post_meta( $rid, '_idn_req_genres', true );
						$src        = (string) get_post_meta( $rid, '_idn_req_source_url', true );
						$cur_st     = (string) get_post_meta( $rid, '_idn_req_status', true ) ?: 'pending';
						$admin_note = (string) get_post_meta( $rid, '_idn_req_admin_note', true );
						$novel_id   = (int) get_post_meta( $rid, '_idn_req_novel_id', true );
						$novel_url  = (string) get_post_meta( $rid, '_idn_req_novel_url', true );
						$guest_name = (string) get_post_meta( $rid, '_idn_req_guest_name', true );
						$author_obj = $p->post_author ? get_userdata( $p->post_author ) : null;
						$author_str = $author_obj ? $author_obj->display_name : ( $guest_name ? $guest_name . ' (Tamu)' : 'Tamu' );
						$is_unpub   = ( $p->post_status !== 'publish' );
						?>
						<tr>
							<td style="text-align:center;">
								<strong style="font-size:18px;display:block;">▲ <?php echo intval( $votes ); ?></strong>
								<?php if ( $is_unpub ) : ?>
									<span style="display:inline-block;margin-top:4px;padding:2px 6px;border-radius:4px;background:#fef3c7;color:#92400e;font-size:11px;font-weight:700;">Tersembunyi</span>
								<?php endif; ?>
							</td>
							<td>
								<strong style="font-size:14px;"><?php echo esc_html( $p->post_title ); ?></strong>
								<?php if ( $alt ) : ?>
									<div style="color:#64748b;font-size:12px;">Alternatif/Raw: <?php echo esc_html( $alt ); ?></div>
								<?php endif; ?>
								<div style="margin:5px 0;font-size:12px;">
									<span style="background:#e2e8f0;padding:2px 7px;border-radius:4px;font-weight:600;"><?php echo esc_html( $origins[ $orig ]['label'] ?? strtoupper( $orig ) ); ?></span>
									<?php if ( is_array( $genres ) && ! empty( $genres ) ) : ?>
										<span style="margin-left:6px;color:#475569;"><?php echo esc_html( implode( ', ', $genres ) ); ?></span>
									<?php endif; ?>
								</div>
								<div style="margin-top:6px;white-space:pre-wrap;color:#334155;max-width:460px;"><?php echo esc_html( $p->post_content ); ?></div>
								<?php if ( $src ) : ?>
									<div style="margin-top:6px;"><a href="<?php echo esc_url( $src ); ?>" target="_blank" rel="noopener noreferrer">🔗 Buka Sumber / Raw &rarr;</a></div>
								<?php endif; ?>
							</td>
							<td>
								<strong><?php echo esc_html( $author_str ); ?></strong><br>
								<small><?php echo esc_html( get_date_from_gmt( $p->post_date_gmt, 'd M Y, H:i' ) ); ?></small>
							</td>
							<td>
								<form method="post" style="display:flex;flex-direction:column;gap:6px;">
									<?php wp_nonce_field( 'idn_req_item_action', 'idn_req_item_nonce' ); ?>
									<input type="hidden" name="req_id" value="<?php echo intval( $rid ); ?>">

									<select name="req_status" style="width:100%;">
										<?php foreach ( $statuses as $skey => $sinfo ) : ?>
											<option value="<?php echo esc_attr( $skey ); ?>" <?php selected( $cur_st, $skey ); ?>>
												<?php echo esc_html( $sinfo['icon'] . ' ' . $sinfo['label'] ); ?>
											</option>
										<?php endforeach; ?>
									</select>

									<textarea name="admin_note" rows="2" placeholder="Catatan penerjemah / alasan diterima atau ditolak..." style="width:100%;"><?php echo esc_textarea( $admin_note ); ?></textarea>

									<select name="novel_id" style="width:100%;">
										<option value="0">— Tautkan ke Novel di Idnoveland (opsional) —</option>
										<?php foreach ( $catalog_novels as $cn ) : ?>
											<option value="<?php echo intval( $cn->ID ); ?>" <?php selected( $novel_id, $cn->ID ); ?>>
												<?php echo esc_html( $cn->post_title ); ?>
											</option>
										<?php endforeach; ?>
									</select>

									<input type="url" name="novel_url" value="<?php echo esc_attr( $novel_url ); ?>" placeholder="Atau tempel URL novel secara manual..." style="width:100%;">

									<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:2px;">
										<button type="submit" name="idn_req_update_item" value="1" class="button button-primary button-small">Simpan</button>
										<?php if ( $is_unpub ) : ?>
											<button type="submit" name="idn_req_update_item" value="1" onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=do_publish value=1>');" class="button button-small">Setujui &amp; Tampilkan</button>
										<?php endif; ?>
										<button type="submit" name="idn_req_update_item" value="1" onclick="if(!confirm('Hapus request ini?')) return false; this.form.insertAdjacentHTML('beforeend','<input type=hidden name=do_trash value=1>');" class="button button-small" style="color:#b91c1c;">Hapus</button>
									</div>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
}