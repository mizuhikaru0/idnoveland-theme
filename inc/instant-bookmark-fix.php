<?php
/**
 * Idnoveland: Tombol Simpan ke Rak Instan (0ms, Bersih Tanpa Centang Nyangkut, 100% Sinkron Database)
 * File: madara-child/inc/instant-bookmark-fix.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. CEK STATUS BOOKMARK DARI SEMUA META MADARA (SINKRON DENGAN RAK BUKU)
   ========================================================================== */
function idnoveland_ibf_is_bookmarked( $user_id, $post_id ) {
	$user_id = absint( $user_id );
	$post_id = absint( $post_id );
	if ( ! $user_id || ! $post_id ) {
		return false;
	}

	// Cek seluruh user_meta yang mengandung 'bookmark' dan 'manga'
	$all_user_meta = get_user_meta( $user_id );
	if ( is_array( $all_user_meta ) ) {
		foreach ( $all_user_meta as $mkey => $mvals ) {
			$lower_key = strtolower( (string) $mkey );
			if ( strpos( $lower_key, 'bookmark' ) === false || strpos( $lower_key, 'manga' ) === false ) {
				continue;
			}
			foreach ( (array) $mvals as $mv ) {
				$arr = maybe_unserialize( $mv );
				if ( ! is_array( $arr ) ) {
					continue;
				}
				foreach ( $arr as $k => $entry ) {
					$pid = 0;
					if ( is_array( $entry ) ) {
						$pid = absint( $entry['id'] ?? ( $entry['post_id'] ?? ( $entry['manga_id'] ?? 0 ) ) );
					} elseif ( is_numeric( $entry ) ) {
						$pid = absint( $entry );
					}
					if ( $pid === $post_id || ( is_numeric( $k ) && absint( $k ) === $post_id && $pid === 0 ) ) {
						return true;
					}
				}
			}
		}
	}

	// Cek post_meta _wp_user_bookmarked
	$pm_users = maybe_unserialize( get_post_meta( $post_id, '_wp_user_bookmarked', true ) );
	if ( is_array( $pm_users ) ) {
		foreach ( $pm_users as $u ) {
			if ( (int) $u === (int) $user_id ) {
				return true;
			}
		}
	} elseif ( is_numeric( $pm_users ) && (int) $pm_users === (int) $user_id ) {
		return true;
	}

	return false;
}

/* ==========================================================================
   2. FILTER TEKS SERVER (BOOKMARK & KOMENTAR) SEJAK HTML PERTAMA DICETAK
   ========================================================================== */
add_filter( 'gettext', 'idnoveland_ibf_server_label_filter', 9999, 3 );
function idnoveland_ibf_server_label_filter( $translated, $text, $domain ) {
	if ( is_admin() || wp_doing_ajax() ) {
		return $translated;
	}
	if ( $text === 'Bookmark This' || $translated === 'Bookmark This' ) {
		return 'Simpan ke Rak';
	}
	if ( $text === 'Bookmarked' || $translated === 'Bookmarked' || $text === 'You bookmarked this' || $translated === 'You bookmarked this' ) {
		return 'Tersimpan di Rak';
	}
	if ( preg_match( '/^(\d+)\s+comments?$/i', trim( $translated ), $m ) ) {
		return $m[1] . ' komentar';
	}
	return $translated;
}

add_filter( 'ngettext', 'idnoveland_ibf_server_ngettext_filter', 9999, 5 );
function idnoveland_ibf_server_ngettext_filter( $translation, $single, $plural, $number, $domain ) {
	if ( is_admin() || wp_doing_ajax() ) {
		return $translation;
	}
	if ( strpos( strtolower( $plural ), 'comment' ) !== false ) {
		return absint( $number ) . ' komentar';
	}
	return $translation;
}

/* ==========================================================================
   3. ENDPOINT AJAX RINGAN: SIMPAN / HAPUS BERSIH DI SEMUA META MADARA
   ========================================================================== */
add_action( 'wp_ajax_idn_instant_toggle_bookmark', 'idnoveland_ibf_ajax_toggle' );
function idnoveland_ibf_ajax_toggle() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => 'Silakan masuk terlebih dahulu.' ), 401 );
	}

	$user_id = get_current_user_id();
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$target  = isset( $_POST['target'] ) ? sanitize_key( $_POST['target'] ) : '';

	if ( ! $post_id || get_post_type( $post_id ) !== 'wp-manga' ) {
		wp_send_json_error( array( 'message' => 'Novel tidak valid.' ), 400 );
	}

	if ( $target !== 'add' && $target !== 'remove' ) {
		$target = idnoveland_ibf_is_bookmarked( $user_id, $post_id ) ? 'remove' : 'add';
	}

	// A. Bersihkan novel ini dari SEMUA user_meta Madara yang mengandung 'bookmark' + 'manga'
	$all_user_meta = get_user_meta( $user_id );
	$found_primary = false;

	if ( is_array( $all_user_meta ) ) {
		foreach ( $all_user_meta as $mkey => $mvals ) {
			$lower_key = strtolower( (string) $mkey );
			if ( strpos( $lower_key, 'bookmark' ) === false || strpos( $lower_key, 'manga' ) === false ) {
				continue;
			}
			if ( $mkey === '_wp_manga_bookmark' ) {
				$found_primary = true;
			}

			$cur = get_user_meta( $user_id, $mkey, true );
			$arr = maybe_unserialize( $cur );
			if ( ! is_array( $arr ) ) {
				$arr = array();
			}

			$filtered = array();
			foreach ( $arr as $k => $entry ) {
				$eid = 0;
				if ( is_array( $entry ) ) {
					$eid = absint( $entry['id'] ?? ( $entry['post_id'] ?? ( $entry['manga_id'] ?? 0 ) ) );
				} elseif ( is_numeric( $entry ) ) {
					$eid = absint( $entry );
				}
				if ( $eid === $post_id || ( is_numeric( $k ) && absint( $k ) === $post_id && $eid === 0 ) ) {
					continue;
				}
				$filtered[] = $entry;
			}

			if ( $target === 'add' && $mkey === '_wp_manga_bookmark' ) {
				$filtered[] = array(
					'id' => $post_id,
					'c'  => 0,
					'p'  => 1,
					't'  => time(),
				);
			}

			update_user_meta( $user_id, $mkey, array_values( $filtered ) );
		}
	}

	// Jika user belum pernah punya meta _wp_manga_bookmark sama sekali dan aksi = add
	if ( $target === 'add' && ! $found_primary ) {
		update_user_meta(
			$user_id,
			'_wp_manga_bookmark',
			array(
				array(
					'id' => $post_id,
					'c'  => 0,
					'p'  => 1,
					't'  => time(),
				),
			)
		);
	}

	// B. Perbarui post_meta _wp_user_bookmarked
	$pm_users = maybe_unserialize( get_post_meta( $post_id, '_wp_user_bookmarked', true ) );
	if ( ! is_array( $pm_users ) ) {
		$pm_users = is_numeric( $pm_users ) ? array( (int) $pm_users ) : array();
	}

	$pm_clean = array();
	foreach ( $pm_users as $u ) {
		$uid = (int) $u;
		if ( $uid > 0 && $uid !== (int) $user_id ) {
			$pm_clean[] = $uid;
		}
	}
	if ( $target === 'add' ) {
		$pm_clean[] = (int) $user_id;
	}
	update_post_meta( $post_id, '_wp_user_bookmarked', array_values( array_unique( $pm_clean ) ) );

	// Bersihkan cache object & post agar pembacaan berikutnya langsung akurat
	clean_user_cache( $user_id );
	clean_post_cache( $post_id );

	$verified_state = idnoveland_ibf_is_bookmarked( $user_id, $post_id );

	wp_send_json_success(
		array(
			'bookmarked' => $verified_state,
			'post_id'    => $post_id,
		)
	);
}

/* ==========================================================================
   4. ENDPOINT CEK STATUS RINGAN (TAHAN LITESPEED CACHE & BFCACHE)
   ========================================================================== */
add_action( 'wp_ajax_idn_instant_bookmark_status', 'idnoveland_ibf_ajax_status' );
add_action( 'wp_ajax_nopriv_idn_instant_bookmark_status', 'idnoveland_ibf_ajax_status' );
function idnoveland_ibf_ajax_status() {
	if ( ! is_user_logged_in() ) {
		wp_send_json_success(
			array(
				'isLoggedIn' => false,
				'bookmarked' => false,
			)
		);
	}
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	wp_send_json_success(
		array(
			'isLoggedIn' => true,
			'bookmarked' => idnoveland_ibf_is_bookmarked( get_current_user_id(), $post_id ),
		)
	);
}

/* ==========================================================================
   5. KONTROL VISUAL & INTERAKSI TOMBOL DI HALAMAN INFO NOVEL
   ========================================================================== */
add_action( 'wp_footer', 'idnoveland_ibf_frontend_script', 999 );
function idnoveland_ibf_frontend_script() {
	if ( is_admin() || ! is_singular( 'wp-manga' ) ) {
		return;
	}

	$post_id      = get_queried_object_id();
	$is_logged_in = is_user_logged_in();
	$is_bm        = $is_logged_in ? idnoveland_ibf_is_bookmarked( get_current_user_id(), $post_id ) : false;
	$cfg          = array(
		'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
		'postId'     => absint( $post_id ),
		'isLoggedIn' => $is_logged_in,
		'bookmarked' => $is_bm,
	);
	?>
	<style id="idn-instant-bm-css">
		.manga-action .add-bookmark,
		.manga-action .add-bookmark * {
			cursor: pointer !important;
			user-select: none !important;
			-webkit-tap-highlight-color: transparent !important;
		}
		.manga-action .add-bookmark {
			position: relative;
			z-index: 2;
			transition: background-color 0.15s ease, border-color 0.15s ease;
		}
		/* Sembunyikan ikon bawaan Madara di dalam tombol bookmark dan pakai ikon bersih kita sendiri */
		.manga-action .add-bookmark i,
		.manga-action .add-bookmark svg.idn-native-bm-icon {
			display: none !important;
		}
		.manga-action .add-bookmark .action_detail {
			display: inline-flex !important;
			align-items: center !important;
			justify-content: center !important;
			gap: 7px !important;
		}
		.manga-action .add-bookmark.idn-bm-active {
			border-color: rgba(59, 130, 246, 0.55) !important;
			background: rgba(59, 130, 246, 0.14) !important;
		}
		.manga-action .add-bookmark.idn-bm-active .action_detail,
		.manga-action .add-bookmark.idn-bm-active .action_detail span {
			color: #2563eb !important;
		}
		body.text-ui-light .manga-action .add-bookmark.idn-bm-active {
			border-color: rgba(96, 165, 250, 0.55) !important;
			background: rgba(59, 130, 246, 0.22) !important;
		}
		body.text-ui-light .manga-action .add-bookmark.idn-bm-active .action_detail,
		body.text-ui-light .manga-action .add-bookmark.idn-bm-active .action_detail span {
			color: #93c5fd !important;
		}
	</style>
	<script id="idn-instant-bm-js">
	(function() {
		if (window.__idnInstantBookmarkBound) return;
		window.__idnInstantBookmarkBound = true;

		var cfg = <?php echo wp_json_encode( $cfg ); ?>;
		var state = !!cfg.bookmarked;
		var reqSeq = 0;
		var isRendering = false;

		var ICON_BOOKMARK = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path></svg>';
		var ICON_CHECK    = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';

		function isChapterView() {
			return !!document.querySelector('.reading-content');
		}

		function getBookmarkContainers() {
			return document.querySelectorAll('.manga-action .add-bookmark');
		}

		function renderBookmarkUI(isSaved) {
			if (isChapterView()) return;
			isRendering = true;
			state = !!isSaved;

			getBookmarkContainers().forEach(function(box) {
				box.classList.toggle('idn-bm-active', state);
				box.setAttribute('data-idn-bm-state', state ? '1' : '0');

				// Bangun ulang isi .action_detail secara bersih agar tidak ada sisa karakter '✓' yang nyangkut
				var detail = box.querySelector('.action_detail');
				if (detail) {
					detail.innerHTML = (state ? ICON_CHECK : ICON_BOOKMARK) +
						'<span>' + (state ? 'Tersimpan di Rak' : 'Simpan ke Rak') + '</span>';
				}

				var link = box.querySelector('a.wp-manga-action-button[data-action="bookmark"]');
				if (link) {
					link.setAttribute('title', state ? 'Hapus dari Rak' : 'Simpan ke Rak');
				}
			});

			setTimeout(function() {
				isRendering = false;
			}, 0);
		}

		function disarmMadaraNativeBookmark() {
			if (window.jQuery) {
				try {
					window.jQuery(document).off('click', '.wp-manga-action-button');
					window.jQuery('.wp-manga-action-button[data-action="bookmark"]').off('click');
				} catch (e) {}
			}
		}

		function syncFromServer() {
			if (isChapterView() || !cfg.postId) return;
			var fd = new URLSearchParams();
			fd.append('action', 'idn_instant_bookmark_status');
			fd.append('post_id', String(cfg.postId));
			fd.append('_t', String(Date.now()));

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: fd.toString()
			})
			.then(function(r) { return r.json(); })
			.then(function(res) {
				if (res && res.success && res.data && reqSeq === 0) {
					if (typeof res.data.isLoggedIn === 'boolean') {
						cfg.isLoggedIn = res.data.isLoggedIn;
					}
					if (typeof res.data.bookmarked === 'boolean') {
						renderBookmarkUI(res.data.bookmarked);
					}
				}
			})
			.catch(function() {});
		}

		function handleToggleAction() {
			if (!cfg.isLoggedIn) {
				var loginBtn = document.querySelector('#idn-header-login-btn, [data-target="#form-login"], a[href="#form-login"]');
				if (loginBtn) {
					loginBtn.click();
				} else {
					window.location.href = '/wp-login.php?redirect_to=' + encodeURIComponent(window.location.href);
				}
				return;
			}

			var prevState = state;
			var nextState = !prevState;
			var currentSeq = ++reqSeq;

			// 1. Ubah tampilan INSTAN 0ms
			renderBookmarkUI(nextState);

			// 2. Simpan/Hapus ke database di latar belakang
			var fd = new URLSearchParams();
			fd.append('action', 'idn_instant_toggle_bookmark');
			fd.append('post_id', String(cfg.postId));
			fd.append('target', nextState ? 'add' : 'remove');

			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				cache: 'no-store',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: fd.toString()
			})
			.then(function(r) { return r.json(); })
			.then(function(res) {
				if (currentSeq !== reqSeq) return;
				if (!res || !res.success) {
					renderBookmarkUI(prevState);
				} else if (res.data && typeof res.data.bookmarked === 'boolean') {
					renderBookmarkUI(res.data.bookmarked);
				}
			})
			.catch(function() {
				if (currentSeq === reqSeq) {
					renderBookmarkUI(prevState);
				}
			});
		}

		document.addEventListener('click', function(e) {
			var box = e.target.closest('.manga-action .add-bookmark, .wp-manga-action-button[data-action="bookmark"]');
			if (!box || isChapterView()) return;

			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();

			handleToggleAction();
		}, true);

		function watchBookmarkDom() {
			if (typeof MutationObserver === 'undefined' || isChapterView()) return;
			getBookmarkContainers().forEach(function(box) {
				if (box.dataset.idnBmWatched === '1') return;
				box.dataset.idnBmWatched = '1';
				new MutationObserver(function() {
					if (isRendering) return;
					var txt = (box.textContent || '').trim().toLowerCase();
					if (txt.indexOf('bookmark this') !== -1 || txt.indexOf('you bookmarked') !== -1 || txt === 'bookmarked' || txt.indexOf('✓') !== -1) {
						renderBookmarkUI(state);
					}
				}).observe(box, { childList: true, subtree: true, characterData: true });
			});
		}

		function init() {
			if (isChapterView()) return;
			disarmMadaraNativeBookmark();
			renderBookmarkUI(state);
			watchBookmarkDom();
			syncFromServer();
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', init);
		} else {
			init();
		}

		window.addEventListener('pageshow', function() {
			if (isChapterView()) return;
			disarmMadaraNativeBookmark();
			renderBookmarkUI(state);
			watchBookmarkDom();
			syncFromServer();
		});
	})();
	</script>
	<?php
}