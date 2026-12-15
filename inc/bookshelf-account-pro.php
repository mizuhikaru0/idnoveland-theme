<?php
/**
 * Idnoveland: Perbaikan Halaman Rak Buku, Sinkronisasi Bookmark Database & Panel Akun Pro
 * (Baca Bookmark Langsung dari DB Madara, Hapus AJAX, Upload Avatar, Edit Profil & Ganti Password)
 * File: madara-child/inc/bookshelf-account-pro.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. TERAPKAN AVATAR CUSTOM DI SELURUH SITUS (HEADER, RAK BUKU & FORUM KOMENTAR)
   ========================================================================== */
add_filter( 'pre_get_avatar_data', 'idnoveland_custom_user_avatar_filter', 20, 2 );
function idnoveland_custom_user_avatar_filter( $args, $id_or_email ) {
	$user_id = 0;

	if ( is_numeric( $id_or_email ) ) {
		$user_id = (int) $id_or_email;
	} elseif ( $id_or_email instanceof WP_User ) {
		$user_id = (int) $id_or_email->ID;
	} elseif ( $id_or_email instanceof WP_Post ) {
		$user_id = (int) $id_or_email->post_author;
	} elseif ( $id_or_email instanceof WP_Comment ) {
		if ( ! empty( $id_or_email->user_id ) ) {
			$user_id = (int) $id_or_email->user_id;
		} elseif ( ! empty( $id_or_email->comment_author_email ) ) {
			$u = get_user_by( 'email', $id_or_email->comment_author_email );
			if ( $u ) {
				$user_id = (int) $u->ID;
			}
		}
	} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
		$u = get_user_by( 'email', $id_or_email );
		if ( $u ) {
			$user_id = (int) $u->ID;
		}
	}

	if ( $user_id > 0 ) {
		$att_id = (int) get_user_meta( $user_id, '_idn_custom_avatar_id', true );
		if ( $att_id > 0 ) {
			$custom_url = wp_get_attachment_image_url( $att_id, 'thumbnail' );
			if ( $custom_url ) {
				$args['url']          = $custom_url;
				$args['found_avatar'] = true;
			}
		}
	}

	return $args;
}

/* ==========================================================================
   2. BACA & HAPUS BOOKMARK LANGSUNG DARI DATABASE MADARA (ANTI-KOSONG & TAHAN CACHE)
   ========================================================================== */
function idnoveland_get_user_bookmarks_from_db( $user_id ) {
	global $wpdb;
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return array();
	}

	$found = array(); // post_id => array( 'c' => chapter_id, 't' => timestamp )

	// Sumber 1: User Meta bawaan Madara Core (_wp_manga_bookmark & variasi wp_manga_bookmark)
	foreach ( array( '_wp_manga_bookmark', 'wp_manga_bookmark' ) as $meta_key ) {
		$raw = get_user_meta( $user_id, $meta_key, true );
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			continue;
		}
		foreach ( $raw as $k => $entry ) {
			$pid = 0;
			$cid = 0;
			$ts  = 0;

			if ( is_array( $entry ) ) {
				if ( ! empty( $entry['id'] ) ) {
					$pid = (int) $entry['id'];
				} elseif ( ! empty( $entry['post_id'] ) ) {
					$pid = (int) $entry['post_id'];
				} elseif ( is_numeric( $k ) && (int) $k > 0 ) {
					$pid = (int) $k;
				}
				$cid = isset( $entry['c'] ) ? (int) $entry['c'] : 0;
				$ts  = isset( $entry['t'] ) ? (int) $entry['t'] : 0;
			} elseif ( is_numeric( $entry ) && (int) $entry > 0 ) {
				$pid = (int) $entry;
			}

			if ( $pid > 0 ) {
				if ( ! isset( $found[ $pid ] ) ) {
					$found[ $pid ] = array( 'c' => $cid, 't' => $ts );
				} else {
					if ( $cid > 0 && empty( $found[ $pid ]['c'] ) ) {
						$found[ $pid ]['c'] = $cid;
					}
					if ( $ts > $found[ $pid ]['t'] ) {
						$found[ $pid ]['t'] = $ts;
					}
				}
			}
		}
	}

	// Sumber 2: Cross-check dari Post Meta novel (_wp_user_bookmarked) agar tidak ada novel yang terlewat
	$meta_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT pm.post_id, pm.meta_value
			 FROM {$wpdb->postmeta} pm
			 INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			 WHERE pm.meta_key = '_wp_user_bookmarked'
			   AND p.post_type = 'wp-manga'
			   AND p.post_status = 'publish'
			   AND pm.meta_value LIKE %s",
			'%' . $wpdb->esc_like( (string) $user_id ) . '%'
		)
	);

	foreach ( (array) $meta_rows as $mr ) {
		$val = maybe_unserialize( $mr->meta_value );
		$hit = false;
		if ( is_array( $val ) ) {
			foreach ( $val as $u_item ) {
				if ( (int) $u_item === $user_id ) {
					$hit = true;
					break;
				}
			}
		} elseif ( (int) $val === $user_id ) {
			$hit = true;
		}
		if ( $hit && ! isset( $found[ (int) $mr->post_id ] ) ) {
			$found[ (int) $mr->post_id ] = array( 'c' => 0, 't' => 0 );
		}
	}

	if ( empty( $found ) ) {
		return array();
	}

	$ch_table  = $wpdb->prefix . 'manga_chapters';
	$has_chtbl = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) === $ch_table );
	$items     = array();

	foreach ( $found as $pid => $info ) {
		$post = get_post( $pid );
		if ( ! $post || $post->post_type !== 'wp-manga' || $post->post_status !== 'publish' ) {
			continue;
		}

		$novel_url = get_permalink( $pid );
		$cover     = get_the_post_thumbnail_url( $pid, 'medium' );
		$status    = (string) get_post_meta( $pid, '_wp_manga_status', true );
		$st_label  = ( $status === 'end' ) ? 'Tamat' : ( ( $status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );

		$latest_ch  = '';
		$latest_url = $novel_url;
		$saved_ch   = '';
		$saved_url  = '';

		if ( $has_chtbl ) {
			$latest_row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT chapter_name, chapter_slug FROM {$ch_table} WHERE post_id = %d ORDER BY chapter_id DESC LIMIT 1",
					$pid
				)
			);
			if ( $latest_row ) {
				$latest_ch  = (string) $latest_row->chapter_name;
				$latest_url = trailingslashit( $novel_url ) . $latest_row->chapter_slug . '/';
			}

			if ( ! empty( $info['c'] ) ) {
				$saved_row = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT chapter_name, chapter_slug FROM {$ch_table} WHERE post_id = %d AND chapter_id = %d LIMIT 1",
						$pid,
						(int) $info['c']
					)
				);
				if ( $saved_row ) {
					$saved_ch  = (string) $saved_row->chapter_name;
					$saved_url = trailingslashit( $novel_url ) . $saved_row->chapter_slug . '/';
				}
			}
		}

		$items[] = array(
			'id'         => (int) $pid,
			'title'      => get_the_title( $pid ),
			'url'        => $novel_url,
			'cover'      => $cover ? $cover : '',
			'status'     => $st_label,
			'latestCh'   => $latest_ch,
			'latestUrl'  => $latest_url,
			'savedCh'    => $saved_ch,
			'savedUrl'   => $saved_url,
			'bookmarked' => (int) $info['t'],
		);
	}

	usort(
		$items,
		function ( $a, $b ) {
			if ( $a['bookmarked'] !== $b['bookmarked'] ) {
				return $b['bookmarked'] <=> $a['bookmarked'];
			}
			return $b['id'] <=> $a['id'];
		}
	);

	return $items;
}

add_action( 'wp_ajax_idn_get_user_bookmarks', 'idnoveland_ajax_get_user_bookmarks' );
function idnoveland_ajax_get_user_bookmarks() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => 'Silakan masuk terlebih dahulu.' ), 401 );
	}
	$items = idnoveland_get_user_bookmarks_from_db( get_current_user_id() );
	wp_send_json_success( array( 'items' => $items ) );
}

add_action( 'wp_ajax_idn_remove_user_bookmark', 'idnoveland_ajax_remove_user_bookmark' );
function idnoveland_ajax_remove_user_bookmark() {
	check_ajax_referer( 'idn_account_nonce', 'nonce' );

	$user_id = get_current_user_id();
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

	if ( ! $user_id || ! $post_id ) {
		wp_send_json_error( array( 'message' => 'Permintaan tidak valid.' ), 400 );
	}

	// 1. Hapus dari user_meta (_wp_manga_bookmark & wp_manga_bookmark)
	foreach ( array( '_wp_manga_bookmark', 'wp_manga_bookmark' ) as $meta_key ) {
		$raw = get_user_meta( $user_id, $meta_key, true );
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			continue;
		}
		$updated = array();
		foreach ( $raw as $k => $entry ) {
			$pid = 0;
			if ( is_array( $entry ) ) {
				if ( ! empty( $entry['id'] ) ) {
					$pid = (int) $entry['id'];
				} elseif ( ! empty( $entry['post_id'] ) ) {
					$pid = (int) $entry['post_id'];
				} elseif ( is_numeric( $k ) ) {
					$pid = (int) $k;
				}
			} elseif ( is_numeric( $entry ) ) {
				$pid = (int) $entry;
			}

			if ( $pid !== $post_id ) {
				$updated[] = $entry;
			}
		}
		update_user_meta( $user_id, $meta_key, $updated );
	}

	// 2. Hapus user_id dari post_meta novel (_wp_user_bookmarked) agar tombol di halaman novel ikut tersinkron
	$users = get_post_meta( $post_id, '_wp_user_bookmarked', true );
	if ( is_array( $users ) ) {
		$filtered = array();
		foreach ( $users as $u_item ) {
			if ( (int) $u_item !== $user_id ) {
				$filtered[] = $u_item;
			}
		}
		update_post_meta( $post_id, '_wp_user_bookmarked', array_values( $filtered ) );
		clean_post_cache( $post_id );
	}

	wp_send_json_success(
		array(
			'removedId' => $post_id,
			'remaining' => count( idnoveland_get_user_bookmarks_from_db( $user_id ) ),
		)
	);
}

/* ==========================================================================
   3. ENDPOINT AJAX: SIMPAN PROFIL, UPLOAD AVATAR, RESET AVATAR & GANTI PASSWORD
   ========================================================================== */
add_action( 'wp_ajax_idn_save_account_profile', 'idnoveland_ajax_save_account_profile' );
function idnoveland_ajax_save_account_profile() {
	check_ajax_referer( 'idn_account_nonce', 'nonce' );

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		wp_send_json_error( array( 'message' => 'Sesi login tidak valid.' ), 403 );
	}

	$display_name = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
	$user_email   = isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '';

	$len = function_exists( 'mb_strlen' ) ? mb_strlen( $display_name ) : strlen( $display_name );
	if ( $len < 2 || $len > 40 ) {
		wp_send_json_error( array( 'message' => 'Nama tampilan harus antara 2 hingga 40 karakter.' ), 400 );
	}

	if ( ! is_email( $user_email ) ) {
		wp_send_json_error( array( 'message' => 'Format alamat email tidak valid.' ), 400 );
	}

	$existing_id = email_exists( $user_email );
	if ( $existing_id && (int) $existing_id !== $user_id ) {
		wp_send_json_error( array( 'message' => 'Email tersebut sudah digunakan oleh akun lain.' ), 400 );
	}

	$res = wp_update_user(
		array(
			'ID'           => $user_id,
			'display_name' => $display_name,
			'nickname'     => $display_name,
			'user_email'   => $user_email,
		)
	);

	if ( is_wp_error( $res ) ) {
		wp_send_json_error( array( 'message' => $res->get_error_message() ), 500 );
	}

	wp_send_json_success(
		array(
			'message'     => 'Profil berhasil diperbarui.',
			'displayName' => $display_name,
			'email'       => $user_email,
		)
	);
}

add_action( 'wp_ajax_idn_change_account_password', 'idnoveland_ajax_change_account_password' );
function idnoveland_ajax_change_account_password() {
	check_ajax_referer( 'idn_account_nonce', 'nonce' );

	$user = wp_get_current_user();
	if ( ! $user || ! $user->ID ) {
		wp_send_json_error( array( 'message' => 'Sesi login tidak valid.' ), 403 );
	}

	$current_pass = isset( $_POST['current_pass'] ) ? (string) wp_unslash( $_POST['current_pass'] ) : '';
	$new_pass     = isset( $_POST['new_pass'] ) ? (string) wp_unslash( $_POST['new_pass'] ) : '';
	$confirm_pass = isset( $_POST['confirm_pass'] ) ? (string) wp_unslash( $_POST['confirm_pass'] ) : '';

	if ( ! wp_check_password( $current_pass, $user->user_pass, $user->ID ) ) {
		wp_send_json_error( array( 'message' => 'Kata sandi saat ini tidak sesuai.' ), 400 );
	}

	if ( strlen( $new_pass ) < 6 ) {
		wp_send_json_error( array( 'message' => 'Kata sandi baru minimal 6 karakter.' ), 400 );
	}

	if ( $new_pass !== $confirm_pass ) {
		wp_send_json_error( array( 'message' => 'Konfirmasi kata sandi baru tidak cocok.' ), 400 );
	}

	wp_set_password( $new_pass, $user->ID );
	wp_set_current_user( $user->ID );
	wp_set_auth_cookie( $user->ID, true );

	wp_send_json_success( array( 'message' => 'Kata sandi berhasil diperbarui.' ) );
}

add_action( 'wp_ajax_idn_upload_account_avatar', 'idnoveland_ajax_upload_account_avatar' );
function idnoveland_ajax_upload_account_avatar() {
	check_ajax_referer( 'idn_account_nonce', 'nonce' );

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		wp_send_json_error( array( 'message' => 'Silakan masuk terlebih dahulu.' ), 403 );
	}

	if ( empty( $_FILES['avatar'] ) || ! empty( $_FILES['avatar']['error'] ) ) {
		wp_send_json_error( array( 'message' => 'Berkas gambar gagal diunggah.' ), 400 );
	}

	if ( (int) $_FILES['avatar']['size'] > 2 * 1024 * 1024 ) {
		wp_send_json_error( array( 'message' => 'Ukuran foto maksimal 2 MB.' ), 400 );
	}

	$allowed_mimes = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'gif'          => 'image/gif',
	);

	$file_check = wp_check_filetype_and_ext( $_FILES['avatar']['tmp_name'], $_FILES['avatar']['name'], $allowed_mimes );
	if ( empty( $file_check['type'] ) || ! @getimagesize( $_FILES['avatar']['tmp_name'] ) ) {
		wp_send_json_error( array( 'message' => 'Gunakan gambar berformat JPG, PNG, WebP, atau GIF.' ), 400 );
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$att_id = media_handle_upload(
		'avatar',
		0,
		array( 'post_title' => 'Avatar User #' . $user_id ),
		array(
			'test_form' => false,
			'mimes'     => $allowed_mimes,
		)
	);

	if ( is_wp_error( $att_id ) ) {
		wp_send_json_error( array( 'message' => $att_id->get_error_message() ), 500 );
	}

	$old_att_id = (int) get_user_meta( $user_id, '_idn_custom_avatar_id', true );
	update_user_meta( $user_id, '_idn_custom_avatar_id', $att_id );

	if ( $old_att_id > 0 && $old_att_id !== (int) $att_id ) {
		wp_delete_attachment( $old_att_id, true );
	}

	$new_url = wp_get_attachment_image_url( $att_id, 'thumbnail' );

	wp_send_json_success(
		array(
			'message'   => 'Foto profil berhasil diperbarui.',
			'avatarUrl' => $new_url,
		)
	);
}

add_action( 'wp_ajax_idn_reset_account_avatar', 'idnoveland_ajax_reset_account_avatar' );
function idnoveland_ajax_reset_account_avatar() {
	check_ajax_referer( 'idn_account_nonce', 'nonce' );

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}

	$old_att_id = (int) get_user_meta( $user_id, '_idn_custom_avatar_id', true );
	delete_user_meta( $user_id, '_idn_custom_avatar_id' );
	if ( $old_att_id > 0 ) {
		wp_delete_attachment( $old_att_id, true );
	}

	wp_send_json_success(
		array(
			'message'   => 'Foto profil dikembalikan ke bawaan.',
			'avatarUrl' => get_avatar_url( $user_id, array( 'size' => 96 ) ),
		)
	);
}

/* ==========================================================================
   4. UPGRADE BOOKMARK REAL-TIME, PANEL AKUN & BERSIHKAN WIDGET SISA
   ========================================================================== */
add_action( 'wp_footer', 'idnoveland_upgrade_bookshelf_account_ui', 105 );
function idnoveland_upgrade_bookshelf_account_ui() {
	$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
	if ( strpos( $req_uri, 'user-settings' ) === false ) {
		return;
	}

	$is_logged_in = is_user_logged_in();
	$user         = $is_logged_in ? wp_get_current_user() : null;
	$has_custom   = $is_logged_in && ( (int) get_user_meta( $user->ID, '_idn_custom_avatar_id', true ) > 0 );
	$bookmarks    = $is_logged_in ? idnoveland_get_user_bookmarks_from_db( $user->ID ) : array();
	$catalog_url  = get_post_type_archive_link( 'wp-manga' ) ? get_post_type_archive_link( 'wp-manga' ) : home_url( '/novel/' );
	$cmt_count    = 0;
	$rank_label   = '🌱 Pembaca Baru';
	$role_label   = 'Pembaca';

	if ( $is_logged_in ) {
		$cmt_count = (int) get_comments(
			array(
				'user_id' => $user->ID,
				'status'  => 'approve',
				'count'   => true,
			)
		);
		if ( $cmt_count >= 150 ) {
			$rank_label = '👑 Sesepuh Forum';
		} elseif ( $cmt_count >= 50 ) {
			$rank_label = '⭐ Pengulas Andal';
		} elseif ( $cmt_count >= 20 ) {
			$rank_label = '💬 Komentator Setia';
		} elseif ( $cmt_count >= 5 ) {
			$rank_label = '📖 Pembaca Aktif';
		}

		if ( user_can( $user->ID, 'manage_options' ) ) {
			$role_label = 'Admin';
		} elseif ( user_can( $user->ID, 'edit_posts' ) ) {
			$role_label = 'Penerjemah';
		}
	}

	$acc_cfg = array(
		'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
		'nonce'        => wp_create_nonce( 'idn_account_nonce' ),
		'isLoggedIn'   => $is_logged_in,
		'isStaff'      => $is_logged_in && current_user_can( 'edit_posts' ),
		'adminUrl'     => admin_url(),
		'catalogUrl'   => $catalog_url,
		'logoutUrl'    => wp_logout_url( home_url( '/' ) ),
		'username'     => $is_logged_in ? $user->user_login : '',
		'displayName'  => $is_logged_in ? $user->display_name : '',
		'email'        => $is_logged_in ? $user->user_email : '',
		'avatarUrl'    => $is_logged_in ? get_avatar_url( $user->ID, array( 'size' => 128 ) ) : '',
		'hasCustomAva' => $has_custom,
		'commentCount' => $cmt_count,
		'rankLabel'    => $rank_label,
		'roleLabel'    => $role_label,
		'bookmarks'    => $bookmarks,
	);
	?>
	<style id="idn-bm-enhance-css">
		.idn-bm-card__thumb > a {
			display: block;
			width: 100%;
			height: 100%;
		}
		.idn-bm-status {
			position: absolute;
			left: 8px;
			bottom: 8px;
			padding: 2px 8px;
			border-radius: 999px;
			font-size: 10.5px;
			font-weight: 700;
			background: rgba(15, 23, 42, 0.84);
			color: #f8fafc;
			backdrop-filter: blur(4px);
		}
		.idn-bm-status.is-done {
			background: rgba(37, 99, 235, 0.9);
		}
		.idn-bm-card__meta {
			display: flex;
			flex-direction: column;
			gap: 3px;
			margin-top: 6px;
		}
		.idn-bm-card__saved {
			font-size: 11.5px;
			font-weight: 600;
			color: #10b981 !important;
			text-decoration: none !important;
			white-space: nowrap;
			overflow: hidden;
			text-overflow: ellipsis;
		}
		.idn-bm-card__ch {
			white-space: nowrap;
			overflow: hidden;
			text-overflow: ellipsis;
		}
	</style>
	<script>
	document.addEventListener('DOMContentLoaded', function() {
		const acc = <?php echo wp_json_encode( $acc_cfg ); ?>;
		const app = document.getElementById('idn-bookshelf-app');
		if (!app) return;

		const esc = s => String(s || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

		// 1. Geser horizontal tab bar ke posisi tab aktif (tetap bisa digeser kanan-kiri bebas)
		const activeTabBtn = app.querySelector('.idn-bs-tab.is-active');
		if (activeTabBtn && typeof activeTabBtn.scrollIntoView === 'function') {
			activeTabBtn.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
		}

		// 2. Sembunyikan seluruh widget / sidebar bawaan Madara (mis. NOVEL TAMAT) pada halaman /user-settings/
		document.querySelectorAll('.sidebar-col, #main-sidebar, .c-sidebar, .main-bottom-sidebar, .bottom-sidebar, .widget_manga_recent').forEach(el => {
			el.style.setProperty('display', 'none', 'important');
		});
		const pageContainer = app.parentElement;
		if (pageContainer) {
			Array.from(pageContainer.children).forEach(child => {
				if (child !== app && !child.classList.contains('idn-bookshelf-app')) {
					child.style.setProperty('display', 'none', 'important');
				}
			});
		}

		// ==================================================================
		// 3. SINKRONKAN & RENDER ULANG BOOKMARK LANGSUNG DARI DATABASE MADARA
		// ==================================================================
		if (acc.isLoggedIn) {
			let bmItems = Array.isArray(acc.bookmarks) ? acc.bookmarks.slice() : [];
			const statBmEl = document.getElementById('idn-stat-bookmark');
			const tabBmBtn = app.querySelector('.idn-bs-tab[data-bs-tab="bookmark"]');
			const bmHost = document.getElementById('idn-bookmark-list');

			function renderDbBookmarks() {
				if (statBmEl) statBmEl.textContent = String(bmItems.length);
				if (tabBmBtn) tabBmBtn.textContent = 'Bookmark (' + bmItems.length + ')';
				if (!bmHost) return;

				if (!bmItems.length) {
					bmHost.innerHTML =
						'<div class="idn-bs-empty">' +
							'<h3>Rak bookmark masih kosong</h3>' +
							'<p>Tekan tombol <strong>Bookmark</strong> di halaman info novel atau saat membaca chapter untuk menyimpannya di sini.</p>' +
							'<a href="' + esc(acc.catalogUrl) + '" class="idn-bs-cta">Cari Novel Favorit</a>' +
						'</div>';
					return;
				}

				bmHost.innerHTML =
					'<div class="idn-bm-grid">' +
						bmItems.map(function(bm) {
							const coverHtml = bm.cover
								? '<img src="' + esc(bm.cover) + '" alt="' + esc(bm.title) + '" loading="lazy">'
								: '<span style="display:flex;width:100%;height:100%;align-items:center;justify-content:center;color:#fff;font-weight:800;">IDN</span>';
							const statusBadge = '<span class="idn-bm-status ' + (bm.status === 'Tamat' ? 'is-done' : '') + '">' + esc(bm.status) + '</span>';
							const savedHtml = bm.savedCh
								? '<a href="' + esc(bm.savedUrl || bm.url) + '" class="idn-bm-card__saved">🔖 Ditandai: ' + esc(bm.savedCh) + '</a>'
								: '';
							const latestHtml = bm.latestCh
								? '<a href="' + esc(bm.latestUrl || bm.url) + '" class="idn-bm-card__ch">Terbaru: ' + esc(bm.latestCh) + '</a>'
								: '';

							return (
								'<article class="idn-bm-card" data-bm-id="' + bm.id + '">' +
									'<div class="idn-bm-card__thumb">' +
										'<a href="' + esc(bm.url) + '">' + coverHtml + '</a>' +
										statusBadge +
										'<button type="button" class="idn-bm-remove" data-bm-remove="' + bm.id + '" title="Hapus dari Bookmark">✕</button>' +
									'</div>' +
									'<div class="idn-bm-card__body">' +
										'<h3 class="idn-bm-card__title"><a href="' + esc(bm.url) + '">' + esc(bm.title) + '</a></h3>' +
										'<div class="idn-bm-card__meta">' + savedHtml + latestHtml + '</div>' +
									'</div>' +
								'</article>'
							);
						}).join('') +
					'</div>';

				bmHost.querySelectorAll('[data-bm-remove]').forEach(function(btn) {
					btn.addEventListener('click', function() {
						const pid = parseInt(btn.dataset.bmRemove, 10);
						if (!pid || !confirm('Hapus novel ini dari daftar bookmark Anda?')) return;
						btn.disabled = true;

						const body = new URLSearchParams();
						body.append('action', 'idn_remove_user_bookmark');
						body.append('nonce', acc.nonce);
						body.append('post_id', String(pid));

						fetch(acc.ajaxUrl, {
							method: 'POST',
							headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
							body: body.toString()
						})
						.then(r => r.json())
						.then(res => {
							if (!res.success) {
								alert((res.data && res.data.message) || 'Gagal menghapus bookmark.');
								btn.disabled = false;
								return;
							}
							bmItems = bmItems.filter(x => Number(x.id) !== pid);
							renderDbBookmarks();
						})
						.catch(() => {
							alert('Koneksi bermasalah. Coba lagi.');
							btn.disabled = false;
						});
					});
				});
			}

			// Render instan dari data server
			renderDbBookmarks();

			// Jika pengguna datang lewat ?tab=bookmark, pastikan tab Bookmark aktif
			const urlParams = new URLSearchParams(window.location.search);
			if (urlParams.get('tab') === 'bookmark' && tabBmBtn) {
				tabBmBtn.click();
			}

			// Refresh ringan lewat AJAX agar tetap akurat meski halaman sempat ter-cache
			const refreshBody = new URLSearchParams({ action: 'idn_get_user_bookmarks' });
			fetch(acc.ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: refreshBody.toString()
			})
			.then(r => r.json())
			.then(res => {
				if (res && res.success && res.data && Array.isArray(res.data.items)) {
					bmItems = res.data.items;
					renderDbBookmarks();
				}
			})
			.catch(() => {});
		}

		// ==================================================================
		// 4. PANEL PENGATURAN AKUN LENGKAP DI DALAM #idn-account-slot
		// ==================================================================
		if (!acc.isLoggedIn) return;
		const accSlot = document.getElementById('idn-account-slot');
		if (!accSlot) return;

		accSlot.innerHTML = `
			<div class="idn-acc-grid">
				<!-- Kartu Status & Foto Profil -->
				<div class="idn-acc-section">
					<div class="idn-acc-sec-head">
						<div>
							<h3 class="idn-acc-title">Foto Profil &amp; Pangkat</h3>
							<p class="idn-acc-desc">Avatar otomatis dipakai di Header, Rak Buku, dan Forum Komentar.</p>
						</div>
						<div class="idn-acc-badges">
							<span class="idn-acc-badge is-role">${esc(acc.roleLabel)}</span>
							<span class="idn-acc-badge">${esc(acc.rankLabel)} • ${acc.commentCount} komentar</span>
						</div>
					</div>

					<div class="idn-acc-avatar-row">
						<img id="idn-acc-avatar-preview" class="idn-acc-avatar-img" src="${esc(acc.avatarUrl)}" alt="">
						<div class="idn-acc-avatar-actions">
							<label class="idn-acc-btn is-primary" for="idn-acc-avatar-file">Pilih Foto Baru</label>
							<input type="file" id="idn-acc-avatar-file" accept="image/jpeg,image/png,image/webp,image/gif" hidden>
							<button type="button" id="idn-acc-avatar-reset" class="idn-acc-btn is-ghost" ${acc.hasCustomAva ? '' : 'hidden'}>Reset Default</button>
							<span class="idn-acc-hint">JPG / PNG / WebP / GIF • Maks. 2 MB</span>
						</div>
					</div>
					<div id="idn-acc-avatar-msg" class="idn-acc-msg" hidden></div>
				</div>

				<!-- Kartu Informasi Dasar -->
				<form id="idn-acc-profile-form" class="idn-acc-section">
					<h3 class="idn-acc-title">Informasi Profil</h3>
					<div class="idn-acc-fields">
						<label class="idn-acc-field">
							<span>Username (tidak dapat diubah)</span>
							<input type="text" value="${esc(acc.username)}" disabled>
						</label>
						<label class="idn-acc-field">
							<span>Nama Tampilan</span>
							<input type="text" name="display_name" maxlength="40" required value="${esc(acc.displayName)}" placeholder="Nama yang tampil di komentar">
						</label>
						<label class="idn-acc-field">
							<span>Alamat Email</span>
							<input type="email" name="user_email" required value="${esc(acc.email)}" placeholder="nama@email.com">
						</label>
					</div>
					<div id="idn-acc-profile-msg" class="idn-acc-msg" hidden></div>
					<div class="idn-acc-form-foot">
						<button type="submit" class="idn-acc-btn is-primary">Simpan Profil</button>
					</div>
				</form>

				<!-- Kartu Keamanan & Kata Sandi -->
				<form id="idn-acc-pass-form" class="idn-acc-section">
					<h3 class="idn-acc-title">Keamanan &amp; Kata Sandi</h3>
					<div class="idn-acc-fields">
						<label class="idn-acc-field">
							<span>Kata Sandi Saat Ini</span>
							<input type="password" name="current_pass" required autocomplete="current-password" placeholder="Masukkan kata sandi lama">
						</label>
						<label class="idn-acc-field">
							<span>Kata Sandi Baru</span>
							<input type="password" name="new_pass" required minlength="6" autocomplete="new-password" placeholder="Minimal 6 karakter">
						</label>
						<label class="idn-acc-field">
							<span>Ulangi Kata Sandi Baru</span>
							<input type="password" name="confirm_pass" required minlength="6" autocomplete="new-password" placeholder="Ketik ulang kata sandi baru">
						</label>
					</div>
					<div id="idn-acc-pass-msg" class="idn-acc-msg" hidden></div>
					<div class="idn-acc-form-foot">
						<button type="submit" class="idn-acc-btn is-primary">Ubah Kata Sandi</button>
					</div>
				</form>

				<!-- Sesi & Keluar -->
				<div class="idn-acc-footer-bar">
					${acc.isStaff ? `<a href="${esc(acc.adminUrl)}" class="idn-acc-btn is-ghost">Buka Dashboard WP Admin</a>` : '<span></span>'}
					<a href="${esc(acc.logoutUrl)}" class="idn-bs-ghost-danger idn-acc-logout-btn">Keluar dari Akun</a>
				</div>
			</div>
		`;

		const showMsg = (el, text, isError) => {
			if (!el) return;
			el.hidden = false;
			el.textContent = text;
			el.className = 'idn-acc-msg ' + (isError ? 'is-error' : 'is-success');
		};

		const syncAvatarEverywhere = (url) => {
			const prev = document.getElementById('idn-acc-avatar-preview');
			if (prev) prev.src = url;
			document.querySelectorAll('.idn-bs-avatar, .idn-user-chip img').forEach(img => {
				if (img.tagName === 'IMG') img.src = url;
			});
		};

		// Upload Avatar
		const avaInput = document.getElementById('idn-acc-avatar-file');
		const avaReset = document.getElementById('idn-acc-avatar-reset');
		const avaMsg = document.getElementById('idn-acc-avatar-msg');

		if (avaInput) {
			avaInput.addEventListener('change', function() {
				const file = this.files && this.files[0];
				if (!file) return;
				if (file.size > 2 * 1024 * 1024) {
					showMsg(avaMsg, 'Ukuran gambar melebihi 2 MB.', true);
					this.value = '';
					return;
				}
				showMsg(avaMsg, 'Mengunggah foto profil...', false);
				const fd = new FormData();
				fd.append('action', 'idn_upload_account_avatar');
				fd.append('nonce', acc.nonce);
				fd.append('avatar', file);

				fetch(acc.ajaxUrl, { method: 'POST', body: fd })
					.then(r => r.json())
					.then(res => {
						if (!res.success) {
							showMsg(avaMsg, (res.data && res.data.message) || 'Gagal mengunggah foto.', true);
							return;
						}
						syncAvatarEverywhere(res.data.avatarUrl);
						if (avaReset) avaReset.hidden = false;
						showMsg(avaMsg, res.data.message, false);
					})
					.catch(() => showMsg(avaMsg, 'Koneksi bermasalah. Coba lagi.', true))
					.finally(() => { avaInput.value = ''; });
			});
		}

		if (avaReset) {
			avaReset.addEventListener('click', function() {
				if (!confirm('Kembalikan foto profil ke bawaan?')) return;
				const body = new URLSearchParams({ action: 'idn_reset_account_avatar', nonce: acc.nonce });
				fetch(acc.ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: body.toString()
				})
				.then(r => r.json())
				.then(res => {
					if (res.success) {
						syncAvatarEverywhere(res.data.avatarUrl);
						avaReset.hidden = true;
						showMsg(avaMsg, res.data.message, false);
					}
				});
			});
		}

		// Simpan Profil
		const profForm = document.getElementById('idn-acc-profile-form');
		const profMsg = document.getElementById('idn-acc-profile-msg');
		if (profForm) {
			profForm.addEventListener('submit', function(e) {
				e.preventDefault();
				const btn = profForm.querySelector('button[type="submit"]');
				btn.disabled = true;
				btn.textContent = 'Menyimpan...';

				const fd = new URLSearchParams();
				fd.append('action', 'idn_save_account_profile');
				fd.append('nonce', acc.nonce);
				fd.append('display_name', profForm.display_name.value.trim());
				fd.append('user_email', profForm.user_email.value.trim());

				fetch(acc.ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: fd.toString()
				})
				.then(r => r.json())
				.then(res => {
					if (!res.success) {
						showMsg(profMsg, (res.data && res.data.message) || 'Gagal menyimpan profil.', true);
						return;
					}
					showMsg(profMsg, res.data.message, false);
					document.querySelectorAll('.idn-bs-heading, .idn-user-chip span').forEach(el => {
						el.textContent = res.data.displayName;
					});
				})
				.catch(() => showMsg(profMsg, 'Koneksi bermasalah.', true))
				.finally(() => {
					btn.disabled = false;
					btn.textContent = 'Simpan Profil';
				});
			});
		}

		// Ubah Kata Sandi
		const passForm = document.getElementById('idn-acc-pass-form');
		const passMsg = document.getElementById('idn-acc-pass-msg');
		if (passForm) {
			passForm.addEventListener('submit', function(e) {
				e.preventDefault();
				const btn = passForm.querySelector('button[type="submit"]');
				btn.disabled = true;
				btn.textContent = 'Memproses...';

				const fd = new URLSearchParams();
				fd.append('action', 'idn_change_account_password');
				fd.append('nonce', acc.nonce);
				fd.append('current_pass', passForm.current_pass.value);
				fd.append('new_pass', passForm.new_pass.value);
				fd.append('confirm_pass', passForm.confirm_pass.value);

				fetch(acc.ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: fd.toString()
				})
				.then(r => r.json())
				.then(res => {
					if (!res.success) {
						showMsg(passMsg, (res.data && res.data.message) || 'Gagal mengubah kata sandi.', true);
						return;
					}
					passForm.reset();
					showMsg(passMsg, res.data.message, false);
				})
				.catch(() => showMsg(passMsg, 'Koneksi bermasalah.', true))
				.finally(() => {
					btn.disabled = false;
					btn.textContent = 'Ubah Kata Sandi';
				});
			});
		}
	});
	</script>
	<?php
}