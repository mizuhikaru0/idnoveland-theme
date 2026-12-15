<?php
/**
 * Idnoveland: Tombol Simpan ke Rak Instan via WordPress REST API (100% Masuk Database & Lintas Device)
 * File: madara-child/inc/instant-bookmark-fix.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. HELPER BACA STATUS BOOKMARK LANGSUNG DARI DATABASE MYSQL (TANPA CACHE)
   ========================================================================== */
function idnoveland_ibf_is_bookmarked( $user_id, $post_id ) {
	global $wpdb;
	$user_id = absint( $user_id );
	$post_id = absint( $post_id );
	if ( ! $user_id || ! $post_id ) {
		return false;
	}

	// Baca langsung dari tabel wp_usermeta agar bebas dari object cache lama
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s",
			$user_id,
			'%bookmark%'
		)
	);

	foreach ( (array) $rows as $row ) {
		$lower_key = strtolower( (string) $row->meta_key );
		if ( strpos( $lower_key, 'manga' ) === false ) {
			continue;
		}
		$arr = maybe_unserialize( $row->meta_value );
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

	// Cek cadangan di tabel wp_postmeta (_wp_user_bookmarked)
	$pm_raw = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_user_bookmarked' LIMIT 1",
			$post_id
		)
	);
	$pm_users = maybe_unserialize( $pm_raw );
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
   2. DAFTARKAN ENDPOINT REST API KHUSUS (KEBAL CACHE & TERVERIFIKASI USER)
   ========================================================================== */
add_action( 'rest_api_init', 'idnoveland_ibf_register_rest_routes' );
function idnoveland_ibf_register_rest_routes() {
	register_rest_route(
		'idnoveland/v1',
		'/bookmark/status/(?P<post_id>\d+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'idnoveland_ibf_rest_get_status',
			'permission_callback' => '__return_true',
		)
	);

	register_rest_route(
		'idnoveland/v1',
		'/bookmark/toggle',
		array(
			'methods'             => 'POST',
			'callback'            => 'idnoveland_ibf_rest_toggle',
			'permission_callback' => function () {
				return is_user_logged_in();
			},
		)
	);
}

function idnoveland_ibf_rest_get_status( WP_REST_Request $request ) {
	nocache_headers();
	$post_id = absint( $request['post_id'] );
	$user_id = get_current_user_id();

	if ( ! $user_id ) {
		return rest_ensure_response(
			array(
				'isLoggedIn' => false,
				'bookmarked' => false,
			)
		);
	}

	return rest_ensure_response(
		array(
			'isLoggedIn' => true,
			'userId'     => $user_id,
			'bookmarked' => idnoveland_ibf_is_bookmarked( $user_id, $post_id ),
		)
	);
}

function idnoveland_ibf_rest_toggle( WP_REST_Request $request ) {
	nocache_headers();
	global $wpdb;

	$user_id = get_current_user_id();
	$post_id = absint( $request->get_param( 'post_id' ) );
	$target  = sanitize_key( (string) $request->get_param( 'target' ) );

	if ( ! $user_id ) {
		return new WP_Error( 'not_logged_in', 'Sesi login habis. Silakan muat ulang halaman.', array( 'status' => 401 ) );
	}
	if ( ! $post_id || get_post_type( $post_id ) !== 'wp-manga' ) {
		return new WP_Error( 'invalid_novel', 'ID novel tidak valid.', array( 'status' => 400 ) );
	}

	if ( $target !== 'add' && $target !== 'remove' ) {
		$target = idnoveland_ibf_is_bookmarked( $user_id, $post_id ) ? 'remove' : 'add';
	}

	// A. Bersihkan novel ini dari SEMUA meta bookmark milik user di database
	$meta_rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s",
			$user_id,
			'%bookmark%'
		)
	);

	$primary_list  = array();
	$has_primary   = false;

	foreach ( (array) $meta_rows as $row ) {
		$mkey      = (string) $row->meta_key;
		$lower_key = strtolower( $mkey );
		if ( strpos( $lower_key, 'manga' ) === false ) {
			continue;
		}

		$arr = maybe_unserialize( $row->meta_value );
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

		if ( $mkey === '_wp_manga_bookmark' ) {
			$has_primary  = true;
			$primary_list = $filtered;
		} else {
			update_user_meta( $user_id, $mkey, array_values( $filtered ) );
		}
	}

	if ( $target === 'add' ) {
		$primary_list[] = array(
			'id' => $post_id,
			'c'  => 0,
			'p'  => 1,
			't'  => time(),
		);
	}

	if ( $has_primary || $target === 'add' ) {
		update_user_meta( $user_id, '_wp_manga_bookmark', array_values( $primary_list ) );
	}

	// B. Perbarui post_meta _wp_user_bookmarked di tabel wp_postmeta
	$pm_raw   = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_wp_user_bookmarked' LIMIT 1",
			$post_id
		)
	);
	$pm_users = maybe_unserialize( $pm_raw );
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

	// Bersihkan cache object & post
	clean_user_cache( $user_id );
	clean_post_cache( $post_id );

	// Verifikasi ulang langsung ke tabel MySQL setelah penulisan
	$saved_in_db = idnoveland_ibf_is_bookmarked( $user_id, $post_id );

	return rest_ensure_response(
		array(
			'success'    => true,
			'bookmarked' => $saved_in_db,
			'postId'     => $post_id,
			'userId'     => $user_id,
		)
	);
}

/* ==========================================================================
   3. FILTER TEKS SERVER (BOOKMARK & KOMENTAR) SEJAK HTML PERTAMA DICETAK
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
   4. KONTROL VISUAL & PENYIMPANAN KE DATABASE DI HALAMAN INFO NOVEL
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
		'restStatusUrl' => esc_url_raw( rest_url( 'idnoveland/v1/bookmark/status/' . absint( $post_id ) ) ),
		'restToggleUrl' => esc_url_raw( rest_url( 'idnoveland/v1/bookmark/toggle' ) ),
		'restNonce'     => wp_create_nonce( 'wp_rest' ),
		'postId'        => absint( $post_id ),
		'isLoggedIn'    => $is_logged_in,
		'bookmarked'    => $is_bm,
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

		function syncFromDatabase() {
			if (isChapterView() || !cfg.postId) return;
			var sep = cfg.restStatusUrl.indexOf('?') === -1 ? '?' : '&';
			fetch(cfg.restStatusUrl + sep + '_t=' + Date.now(), {
				method: 'GET',
				credentials: 'same-origin',
				cache: 'no-store',
				headers: {
					'X-WP-Nonce': cfg.restNonce
				}
			})
			.then(function(r) { return r.json(); })
			.then(function(res) {
				if (res && typeof res.isLoggedIn === 'boolean') {
					cfg.isLoggedIn = res.isLoggedIn;
				}
				if (res && typeof res.bookmarked === 'boolean' && reqSeq === 0) {
					renderBookmarkUI(res.bookmarked);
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

			// 1. Ubah tampilan instan 0ms
			renderBookmarkUI(nextState);

			// 2. Tulis ke database MySQL via WordPress REST API (anti-cache)
			fetch(cfg.restToggleUrl, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				cache: 'no-store',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.restNonce
				},
				body: JSON.stringify({
					post_id: cfg.postId,
					target: nextState ? 'add' : 'remove'
				})
			})
			.then(function(r) {
				if (!r.ok) throw new Error('HTTP ' + r.status);
				return r.json();
			})
			.then(function(res) {
				if (currentSeq !== reqSeq) return;
				if (res && typeof res.bookmarked === 'boolean') {
					renderBookmarkUI(res.bookmarked);
				} else {
					renderBookmarkUI(prevState);
				}
			})
			.catch(function() {
				if (currentSeq === reqSeq) {
					renderBookmarkUI(prevState);
					alert('Gagal menyimpan ke database (sesi login kedaluwarsa). Silakan muat ulang halaman.');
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
			syncFromDatabase();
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
			syncFromDatabase();
		});
	})();
	</script>
	<?php
}