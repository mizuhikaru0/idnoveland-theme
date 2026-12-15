<?php
/**
 * Idnoveland Rich Comment Forum & Per-Chapter Discussion Module
 * File: madara-child/inc/comments-forum.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Saat dipanggil kedua kali oleh comments_template(), cukup render kontainer forum lalu berhenti.
if ( defined( 'IDN_FORUM_MODULE_LOADED' ) ) {
	if ( function_exists( 'idnoveland_render_forum_mount' ) ) {
		idnoveland_render_forum_mount();
	}
	return;
} else {
	define( 'IDN_FORUM_MODULE_LOADED', true );

	/* ==========================================================================
	   HELPER STRING AMAN (FALLBACK JIKA MBSTRING TIDAK AKTIF)
	   ========================================================================== */
	function idnoveland_forum_strlen( $str ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $str ) : strlen( $str );
	}

	function idnoveland_forum_substr( $str, $start, $len ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $str, $start, $len ) : substr( $str, $start, $len );
	}

	/* ==========================================================================
	   1. GANTI TEMPLATE KOMENTAR BAWAAN MADARA PADA HALAMAN NOVEL & CHAPTER
	   ========================================================================== */
	add_filter( 'comments_template', 'idnoveland_override_comments_template', 99 );
	function idnoveland_override_comments_template( $template ) {
		if ( is_singular( 'wp-manga' ) ) {
			return __FILE__;
		}
		return $template;
	}

	function idnoveland_render_forum_mount() {
		if ( ! comments_open() && (int) get_comments_number() === 0 ) {
			return;
		}
		$post_id = get_the_ID();
		$chap    = idnoveland_detect_current_chapter( $post_id );
		?>
		<div id="idn-forum-root"
			class="idn-forum-wrap"
			data-post-id="<?php echo absint( $post_id ); ?>"
			data-is-chapter="<?php echo ! empty( $chap['slug'] ) ? '1' : '0'; ?>"
			data-chapter-slug="<?php echo esc_attr( $chap['slug'] ); ?>"
			data-chapter-title="<?php echo esc_attr( $chap['title'] ); ?>"
			data-chapter-url="<?php echo esc_url( $chap['url'] ); ?>">
			<div class="idn-forum-skeleton">Memuat forum diskusi...</div>
		</div>
		<?php
	}

	/* ==========================================================================
	   2. MUAT ASET CSS & JS KHUSUS HALAMAN NOVEL / CHAPTER
	   ========================================================================== */
	add_action( 'wp_enqueue_scripts', 'idnoveland_enqueue_forum_assets', 105 );
	function idnoveland_enqueue_forum_assets() {
		if ( ! is_singular( 'wp-manga' ) ) {
			return;
		}

		$dir = get_stylesheet_directory();
		$uri = get_stylesheet_directory_uri();

		$css_path = $dir . '/assets/css/comments-forum.css';
		$js_path  = $dir . '/assets/js/comments-forum.js';

		if ( file_exists( $css_path ) ) {
			wp_enqueue_style(
				'idn-comments-forum',
				$uri . '/assets/css/comments-forum.css',
				array( 'idnoveland-child-style' ),
				filemtime( $css_path )
			);
		}

		if ( file_exists( $js_path ) ) {
			wp_enqueue_script(
				'idn-comments-forum',
				$uri . '/assets/js/comments-forum.js',
				array(),
				filemtime( $js_path ),
				true
			);

			$post_id      = get_the_ID();
			$chap         = idnoveland_detect_current_chapter( $post_id );
			$is_logged_in = is_user_logged_in();
			$current_user = $is_logged_in ? wp_get_current_user() : null;

			wp_localize_script(
				'idn-comments-forum',
				'IDN_FORUM_CFG',
				array(
					'ajaxUrl'           => admin_url( 'admin-ajax.php' ),
					'postId'            => absint( $post_id ),
					'isChapter'         => ! empty( $chap['slug'] ),
					'chapterSlug'       => $chap['slug'],
					'chapterTitle'      => $chap['title'],
					'chapterUrl'        => $chap['url'],
					'isLoggedIn'        => $is_logged_in,
					'isAdmin'           => current_user_can( 'manage_options' ),
					'isModerator'       => current_user_can( 'edit_posts' ),
					'currentUserId'     => $is_logged_in ? (int) $current_user->ID : 0,
					'currentUserName'   => $is_logged_in ? $current_user->display_name : '',
					'currentUserAvatar' => $is_logged_in ? get_avatar_url( $current_user->ID, array( 'size' => 72 ) ) : '',
					'loginUrl'          => wp_login_url( get_permalink( $post_id ) ),
					'registerUrl'       => wp_registration_url(),
					'guestStatus'       => $is_logged_in ? array( 'allowed' => true ) : idnoveland_get_guest_limit_status(),
				)
			);
		}
	}

	/* ==========================================================================
	   3. DETEKSI CHAPTER AKTIF & IDENTITAS TAMU (BATAS 1 KOMENTAR / 24 JAM)
	   ========================================================================== */
	function idnoveland_detect_current_chapter( $post_id = 0 ) {
		$post_id = $post_id ? absint( $post_id ) : get_the_ID();
		$slug    = sanitize_title( (string) get_query_var( 'chapter' ) );

		if ( $slug === '' && $post_id ) {
			$manga_path = trim( (string) wp_parse_url( get_permalink( $post_id ), PHP_URL_PATH ), '/' );
			$req_path   = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '', PHP_URL_PATH ), '/' );
			if ( $manga_path !== '' && strpos( $req_path, $manga_path . '/' ) === 0 ) {
				$rest     = substr( $req_path, strlen( $manga_path ) + 1 );
				$segments = array_values( array_filter( explode( '/', $rest ) ) );
				if ( ! empty( $segments ) && $segments[0] !== 'page' ) {
					$slug = sanitize_title( $segments[0] );
				}
			}
		}

		if ( $slug === '' ) {
			return array(
				'slug'  => '',
				'title' => '',
				'url'   => '',
			);
		}

		$title = '';
		global $wpdb;
		$table = $wpdb->prefix . 'manga_chapters';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT chapter_name, chapter_name_extend FROM {$table} WHERE post_id = %d AND chapter_slug = %s LIMIT 1",
					$post_id,
					$slug
				)
			);
			if ( $row ) {
				$title = trim( $row->chapter_name . ( $row->chapter_name_extend ? ' - ' . $row->chapter_name_extend : '' ) );
			}
		}

		if ( $title === '' ) {
			$title = ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
		}

		$url = trailingslashit( get_permalink( $post_id ) ) . $slug . '/';

		return array(
			'slug'  => $slug,
			'title' => $title,
			'url'   => $url,
		);
	}

	function idnoveland_get_visitor_ip_hash() {
		$ip = '';
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip    = trim( $parts[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return hash( 'sha256', wp_salt( 'auth' ) . '|idn_guest|' . $ip );
	}

	function idnoveland_get_guest_limit_status() {
		if ( is_user_logged_in() ) {
			return array(
				'allowed'  => true,
				'used'     => 0,
				'limit'    => 0,
				'waitText' => '',
			);
		}

		$ip_hash = idnoveland_get_visitor_ip_hash();
		$recent  = get_comments(
			array(
				'user_id'    => 0,
				'status'     => array( 'approve', 'hold' ),
				'number'     => 1,
				'orderby'    => 'comment_date_gmt',
				'order'      => 'DESC',
				'date_query' => array(
					array(
						'column' => 'comment_date_gmt',
						'after'  => '24 hours ago',
					),
				),
				'meta_query' => array(
					array(
						'key'   => '_idn_guest_ip_hash',
						'value' => $ip_hash,
					),
				),
			)
		);

		if ( ! empty( $recent ) ) {
			$posted_ts = strtotime( $recent[0]->comment_date_gmt . ' UTC' );
			$unlock_ts = $posted_ts + DAY_IN_SECONDS;
			$left      = max( 60, $unlock_ts - time() );
			$hours     = floor( $left / HOUR_IN_SECONDS );
			$mins      = floor( ( $left % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );
			$wait_text = ( $hours > 0 ? $hours . ' jam ' : '' ) . max( 1, $mins ) . ' menit';

			return array(
				'allowed'  => false,
				'used'     => 1,
				'limit'    => 1,
				'waitText' => $wait_text,
			);
		}

		$t_key = 'idn_glimit_' . substr( $ip_hash, 0, 24 );
		$t_val = (int) get_transient( $t_key );
		if ( $t_val > time() ) {
			$left      = $t_val - time();
			$hours     = floor( $left / HOUR_IN_SECONDS );
			$mins      = floor( ( $left % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );
			$wait_text = ( $hours > 0 ? $hours . ' jam ' : '' ) . max( 1, $mins ) . ' menit';

			return array(
				'allowed'  => false,
				'used'     => 1,
				'limit'    => 1,
				'waitText' => $wait_text,
			);
		}

		return array(
			'allowed'  => true,
			'used'     => 0,
			'limit'    => 1,
			'waitText' => '',
		);
	}

	/* ==========================================================================
	   4. FORMATTER KONTEN FORUM (SPOILER, KUTIPAN, GAMBAR/GIF, MENTION) & LENCANA
	   ========================================================================== */
	function idnoveland_format_forum_comment( $raw ) {
		$text = esc_html( (string) $raw );

		// 1. Tag [img]URL[/img] (maksimal 2 gambar/GIF per komentar)
		$img_count = 0;
		$text      = preg_replace_callback(
			'/\[img\](.*?)\[\/img\]/is',
			function ( $m ) use ( &$img_count ) {
				if ( $img_count >= 2 ) {
					return '';
				}
				$url = esc_url_raw( html_entity_decode( trim( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
				if ( ! preg_match( '/^https?:\/\/.+/i', $url ) ) {
					return '';
				}
				$path          = (string) wp_parse_url( $url, PHP_URL_PATH );
				$host          = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				$is_valid_ext  = (bool) preg_match( '/\.(jpe?g|png|gif|webp)(\?.*)?$/i', $path );
				$is_media_host = ( strpos( $host, 'giphy.com' ) !== false || strpos( $host, 'tenor.com' ) !== false || strpos( $host, 'imgur.com' ) !== false );
				if ( ! $is_valid_ext && ! $is_media_host ) {
					return '';
				}
				$img_count++;
				return '<figure class="idn-cmt-media"><img src="' . esc_url( $url ) . '" loading="lazy" decoding="async" alt="Lampiran komentar" /></figure>';
			},
			$text
		);

		// 2. Tag [quote=Nama]...[/quote] dan [quote]...[/quote]
		$text = preg_replace_callback(
			'/\[quote=([^\]]+)\](.*?)\[\/quote\]/is',
			function ( $m ) {
				return '<blockquote class="idn-cmt-quote"><cite>' . trim( $m[1] ) . '</cite><div>' . trim( $m[2] ) . '</div></blockquote>';
			},
			$text
		);
		$text = preg_replace_callback(
			'/\[quote\](.*?)\[\/quote\]/is',
			function ( $m ) {
				return '<blockquote class="idn-cmt-quote"><div>' . trim( $m[1] ) . '</div></blockquote>';
			},
			$text
		);

		// 3. Tag [spoiler]...[/spoiler]
		$text = preg_replace_callback(
			'/\[spoiler\](.*?)\[\/spoiler\]/is',
			function ( $m ) {
				return '<span class="idn-cmt-spoiler" role="button" tabindex="0" aria-expanded="false" title="Ketuk untuk membuka spoiler"><span class="idn-cmt-spoiler__tag">Spoiler</span><span class="idn-cmt-spoiler__body">' . trim( $m[1] ) . '</span></span>';
			},
			$text
		);

		// 4. Tebal [b] & Miring [i]
		$text = preg_replace( '/\[b\](.*?)\[\/b\]/is', '<strong>$1</strong>', $text );
		$text = preg_replace( '/\[i\](.*?)\[\/i\]/is', '<em>$1</em>', $text );

		// 5. Highlight @Mention
		$text = preg_replace( '/(^|\s)(@[A-Za-z0-9_.\-]{2,32})/u', '$1<span class="idn-cmt-mention">$2</span>', $text );

		// 6. Baris baru rapi
		$text = nl2br( trim( $text ) );

		return $text;
	}

	function idnoveland_get_author_badges( $comment ) {
		$uid    = (int) $comment->user_id;
		$badges = array();

		if ( $uid <= 0 ) {
			$badges[] = array(
				'label' => 'Tamu',
				'class' => 'is-guest',
			);
			return $badges;
		}

		if ( user_can( $uid, 'manage_options' ) ) {
			$badges[] = array(
				'label' => 'Admin',
				'class' => 'is-admin',
			);
		} elseif ( user_can( $uid, 'edit_posts' ) ) {
			$badges[] = array(
				'label' => 'Penerjemah',
				'class' => 'is-translator',
			);
		}

		$t_key = 'idn_ucmt_cnt_' . $uid;
		$count = get_transient( $t_key );
		if ( false === $count ) {
			$count = (int) get_comments(
				array(
					'user_id' => $uid,
					'status'  => 'approve',
					'count'   => true,
				)
			);
			set_transient( $t_key, $count, 10 * MINUTE_IN_SECONDS );
		}

		if ( $count >= 150 ) {
			$badges[] = array( 'label' => '👑 Sesepuh Forum', 'class' => 'rank-legend' );
		} elseif ( $count >= 50 ) {
			$badges[] = array( 'label' => '⭐ Pengulas Andal', 'class' => 'rank-veteran' );
		} elseif ( $count >= 20 ) {
			$badges[] = array( 'label' => '💬 Komentator Setia', 'class' => 'rank-loyal' );
		} elseif ( $count >= 5 ) {
			$badges[] = array( 'label' => '📖 Pembaca Aktif', 'class' => 'rank-active' );
		} else {
			$badges[] = array( 'label' => '🌱 Pembaca Baru', 'class' => 'rank-new' );
		}

		return $badges;
	}

	function idnoveland_relative_time_id( $gmt_datetime ) {
		$ts   = strtotime( $gmt_datetime . ' UTC' );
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

	function idnoveland_serialize_comment_item( $comment, $voter_key = '' ) {
		$cid        = (int) $comment->comment_ID;
		$uid        = (int) $comment->user_id;
		$chap_slug  = (string) get_comment_meta( $cid, '_idn_chapter_slug', true );
		$chap_title = (string) get_comment_meta( $cid, '_idn_chapter_title', true );
		$chap_url   = (string) get_comment_meta( $cid, '_idn_chapter_url', true );
		$pinned     = (int) get_comment_meta( $cid, '_idn_pinned', true ) === 1;
		$edited_at  = (string) get_comment_meta( $cid, '_idn_edited_at', true );
		$upvotes    = (int) get_comment_meta( $cid, '_idn_upvotes', true );
		$likes      = (int) get_comment_meta( $cid, '_idn_likes', true );
		$emoji_cnts = get_comment_meta( $cid, '_idn_emoji_counts', true );
		$voters     = get_comment_meta( $cid, '_idn_voters', true );

		if ( ! is_array( $emoji_cnts ) ) {
			$emoji_cnts = array();
		}
		if ( ! is_array( $voters ) ) {
			$voters = array();
		}

		$my_up     = $voter_key && ! empty( $voters['up'][ $voter_key ] );
		$my_like   = $voter_key && ! empty( $voters['like'][ $voter_key ] );
		$my_emojis = array();
		if ( $voter_key && ! empty( $voters['emoji'] ) && is_array( $voters['emoji'] ) ) {
			foreach ( $voters['emoji'] as $ekey => $elist ) {
				if ( ! empty( $elist[ $voter_key ] ) ) {
					$my_emojis[] = $ekey;
				}
			}
		}

		$created_ts = strtotime( $comment->comment_date_gmt . ' UTC' );
		$can_edit   = false;
		if ( current_user_can( 'manage_options' ) ) {
			$can_edit = true;
		} elseif ( is_user_logged_in() && $uid > 0 && $uid === get_current_user_id() && ( time() - $created_ts ) <= 15 * MINUTE_IN_SECONDS ) {
			$can_edit = true;
		}

		$can_delete = current_user_can( 'manage_options' ) || ( is_user_logged_in() && $uid > 0 && $uid === get_current_user_id() );

		return array(
			'id'           => $cid,
			'parentId'     => (int) $comment->comment_parent,
			'author'       => $comment->comment_author ? $comment->comment_author : 'Pembaca',
			'avatar'       => get_avatar_url( $uid > 0 ? $uid : $comment->comment_author_email, array( 'size' => 72 ) ),
			'badges'       => idnoveland_get_author_badges( $comment ),
			'timeAgo'      => idnoveland_relative_time_id( $comment->comment_date_gmt ),
			'edited'       => $edited_at !== '',
			'pinned'       => $pinned,
			'chapterSlug'  => $chap_slug,
			'chapterTitle' => $chap_title,
			'chapterUrl'   => $chap_url,
			'rawContent'   => $comment->comment_content,
			'htmlContent'  => idnoveland_format_forum_comment( $comment->comment_content ),
			'upvotes'      => max( 0, $upvotes ),
			'likes'        => max( 0, $likes ),
			'emojis'       => $emoji_cnts,
			'myUp'         => $my_up,
			'myLike'       => $my_like,
			'myEmojis'     => $my_emojis,
			'canEdit'      => $can_edit,
			'canDelete'    => $can_delete,
			'replies'      => array(),
		);
	}

	function idnoveland_resolve_voter_key() {
		if ( is_user_logged_in() ) {
			return 'u_' . get_current_user_id();
		}
		$token = isset( $_POST['visitor_token'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor_token'] ) ) : '';
		if ( strlen( $token ) >= 12 ) {
			return 't_' . substr( hash( 'sha256', $token ), 0, 24 );
		}
		return 'g_' . substr( idnoveland_get_visitor_ip_hash(), 0, 24 );
	}

	/* ==========================================================================
	   5. ENDPOINT AJAX: AMBIL DAFTAR DISKUSI, KIRIM, REAKSI, PIN, EDIT & LAPOR
	   ========================================================================== */
	add_action( 'wp_ajax_idn_forum_fetch', 'idnoveland_ajax_forum_fetch' );
	add_action( 'wp_ajax_nopriv_idn_forum_fetch', 'idnoveland_ajax_forum_fetch' );
	function idnoveland_ajax_forum_fetch() {
		$post_id        = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$scope          = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'all';
		$chapter_slug   = isset( $_POST['chapter_slug'] ) ? sanitize_title( wp_unslash( $_POST['chapter_slug'] ) ) : '';
		$filter_chapter = isset( $_POST['filter_chapter'] ) ? sanitize_title( wp_unslash( $_POST['filter_chapter'] ) ) : '';
		$sort           = isset( $_POST['sort'] ) ? sanitize_key( wp_unslash( $_POST['sort'] ) ) : 'newest';
		$page           = max( 1, isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1 );
		$per_page       = 15;
		$voter_key      = idnoveland_resolve_voter_key();

		if ( ! $post_id ) {
			wp_send_json_error( array( 'message' => 'ID novel tidak valid.' ), 400 );
		}

		$all_comments = get_comments(
			array(
				'post_id' => $post_id,
				'status'  => 'approve',
				'orderby' => 'comment_date_gmt',
				'order'   => 'ASC',
			)
		);

		$by_id            = array();
		$chapter_map      = array();
		$chapter_cnt      = 0;
		$general_cnt      = 0;
		$active_chap_slug = ( $scope === 'specific_chapter' && $filter_chapter !== '' ) ? $filter_chapter : $chapter_slug;

		foreach ( $all_comments as $c ) {
			$item   = idnoveland_serialize_comment_item( $c, $voter_key );
			$c_slug = $item['chapterSlug'];

			if ( $c_slug !== '' ) {
				if ( ! isset( $chapter_map[ $c_slug ] ) ) {
					$chapter_map[ $c_slug ] = array(
						'slug'  => $c_slug,
						'title' => $item['chapterTitle'] ? $item['chapterTitle'] : ucwords( str_replace( '-', ' ', $c_slug ) ),
						'count' => 0,
					);
				}
				$chapter_map[ $c_slug ]['count']++;
				if ( $chapter_slug !== '' && $c_slug === $chapter_slug ) {
					$chapter_cnt++;
				}
			} else {
				$general_cnt++;
			}

			$by_id[ $item['id'] ] = $item;
		}

		$roots = array();
		foreach ( $by_id as $cid => &$node ) {
			$pid = $node['parentId'];
			if ( $pid > 0 && isset( $by_id[ $pid ] ) ) {
				if ( $node['chapterSlug'] === '' && $by_id[ $pid ]['chapterSlug'] !== '' ) {
					$node['chapterSlug']  = $by_id[ $pid ]['chapterSlug'];
					$node['chapterTitle'] = $by_id[ $pid ]['chapterTitle'];
					$node['chapterUrl']   = $by_id[ $pid ]['chapterUrl'];
				}
				$by_id[ $pid ]['replies'][] = &$node;
			} else {
				$roots[] = &$node;
			}
		}
		unset( $node );

		$filtered_roots = array_values(
			array_filter(
				$roots,
				function ( $root ) use ( $scope, $active_chap_slug ) {
					if ( $scope === 'chapter' || $scope === 'specific_chapter' ) {
						return $active_chap_slug !== '' && $root['chapterSlug'] === $active_chap_slug;
					}
					if ( $scope === 'general' ) {
						return $root['chapterSlug'] === '';
					}
					return true;
				}
			)
		);

		usort(
			$filtered_roots,
			function ( $a, $b ) use ( $sort ) {
				if ( $a['pinned'] !== $b['pinned'] ) {
					return $a['pinned'] ? -1 : 1;
				}
				if ( $sort === 'popular' ) {
					$score_a = ( $a['upvotes'] * 2 ) + $a['likes'] + array_sum( $a['emojis'] );
					$score_b = ( $b['upvotes'] * 2 ) + $b['likes'] + array_sum( $b['emojis'] );
					if ( $score_a !== $score_b ) {
						return $score_b <=> $score_a;
					}
				}
				if ( $sort === 'oldest' ) {
					return $a['id'] <=> $b['id'];
				}
				return $b['id'] <=> $a['id'];
			}
		);

		$total_roots = count( $filtered_roots );
		$offset      = ( $page - 1 ) * $per_page;
		$paged_items = array_slice( $filtered_roots, $offset, $per_page );
		$has_more    = ( $offset + $per_page ) < $total_roots;

		wp_send_json_success(
			array(
				'items'       => $paged_items,
				'hasMore'     => $has_more,
				'totalRoots'  => $total_roots,
				'counts'      => array(
					'all'     => count( $all_comments ),
					'chapter' => $chapter_cnt,
					'general' => $general_cnt,
				),
				'chapters'    => array_values( $chapter_map ),
				'guestStatus' => idnoveland_get_guest_limit_status(),
			)
		);
	}

	add_action( 'wp_ajax_idn_forum_submit', 'idnoveland_ajax_forum_submit' );
	add_action( 'wp_ajax_nopriv_idn_forum_submit', 'idnoveland_ajax_forum_submit' );
	function idnoveland_ajax_forum_submit() {
		$post_id       = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		$parent_id     = isset( $_POST['parent_id'] ) ? absint( $_POST['parent_id'] ) : 0;
		$raw_content   = isset( $_POST['content'] ) ? trim( wp_unslash( $_POST['content'] ) ) : '';
		$chapter_slug  = isset( $_POST['chapter_slug'] ) ? sanitize_title( wp_unslash( $_POST['chapter_slug'] ) ) : '';
		$chapter_title = isset( $_POST['chapter_title'] ) ? sanitize_text_field( wp_unslash( $_POST['chapter_title'] ) ) : '';
		$chapter_url   = isset( $_POST['chapter_url'] ) ? esc_url_raw( wp_unslash( $_POST['chapter_url'] ) ) : '';
		$voter_key     = idnoveland_resolve_voter_key();

		if ( ! $post_id || get_post_type( $post_id ) !== 'wp-manga' ) {
			wp_send_json_error( array( 'message' => 'Halaman novel tidak ditemukan.' ), 400 );
		}

		if ( idnoveland_forum_strlen( $raw_content ) < 2 ) {
			wp_send_json_error( array( 'message' => 'Komentar terlalu singkat (minimal 2 karakter).' ), 400 );
		}

		if ( idnoveland_forum_strlen( $raw_content ) > 2500 ) {
			wp_send_json_error( array( 'message' => 'Komentar maksimal 2.500 karakter.' ), 400 );
		}

		$is_logged_in = is_user_logged_in();

		if ( ! $is_logged_in ) {
			$guest_status = idnoveland_get_guest_limit_status();
			if ( ! $guest_status['allowed'] ) {
				wp_send_json_error(
					array(
						'code'        => 'guest_limit',
						'message'     => 'Kuota komentar Tamu (1x per 24 jam) sudah terpakai. Silakan masuk atau daftar akun gratis untuk berkomentar bebas tanpa batas!',
						'guestStatus' => $guest_status,
					),
					429
				);
			}

			$text_without_img = preg_replace( '/\[img\].*?\[\/img\]/is', '', $raw_content );
			if ( preg_match_all( '/https?:\/\//i', $text_without_img ) > 1 ) {
				wp_send_json_error( array( 'message' => 'Pengunjung tamu maksimal menyertakan 1 tautan per komentar.' ), 400 );
			}
		}

		if ( $is_logged_in ) {
			$user         = wp_get_current_user();
			$author_name  = $user->display_name;
			$author_email = $user->user_email;
			$user_id      = (int) $user->ID;
		} else {
			$author_name  = isset( $_POST['guest_name'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_name'] ) ) : '';
			$author_email = isset( $_POST['guest_email'] ) ? sanitize_email( wp_unslash( $_POST['guest_email'] ) ) : '';
			$user_id      = 0;

			if ( idnoveland_forum_strlen( $author_name ) < 2 || idnoveland_forum_strlen( $author_name ) > 40 ) {
				wp_send_json_error( array( 'message' => 'Masukkan nama tampilan (2–40 karakter).' ), 400 );
			}
		}

		if ( $parent_id > 0 && $chapter_slug === '' ) {
			$p_slug = (string) get_comment_meta( $parent_id, '_idn_chapter_slug', true );
			if ( $p_slug !== '' ) {
				$chapter_slug  = $p_slug;
				$chapter_title = (string) get_comment_meta( $parent_id, '_idn_chapter_title', true );
				$chapter_url   = (string) get_comment_meta( $parent_id, '_idn_chapter_url', true );
			}
		}

		$bypass_email_req = function () {
			return '0';
		};
		add_filter( 'pre_option_require_name_email', $bypass_email_req );
		add_filter( 'comment_flood_filter', '__return_false' );

		$comment_id = wp_insert_comment(
			array(
				'comment_post_ID'      => $post_id,
				'comment_parent'       => $parent_id,
				'comment_author'       => $author_name,
				'comment_author_email' => $author_email,
				'comment_content'      => $raw_content,
				'user_id'              => $user_id,
				'comment_author_IP'    => sanitize_text_field( wp_unslash( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ) ),
				'comment_agent'        => substr( sanitize_text_field( wp_unslash( isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : '' ) ), 0, 250 ),
				'comment_approved'     => 1,
			)
		);

		remove_filter( 'pre_option_require_name_email', $bypass_email_req );

		if ( ! $comment_id || is_wp_error( $comment_id ) ) {
			wp_send_json_error( array( 'message' => 'Gagal menyimpan komentar. Coba beberapa saat lagi.' ), 500 );
		}

		if ( $chapter_slug !== '' ) {
			update_comment_meta( $comment_id, '_idn_chapter_slug', $chapter_slug );
			update_comment_meta( $comment_id, '_idn_chapter_title', $chapter_title ? $chapter_title : ucwords( str_replace( '-', ' ', $chapter_slug ) ) );
			if ( $chapter_url !== '' ) {
				update_comment_meta( $comment_id, '_idn_chapter_url', $chapter_url );
			}
		}

		if ( ! $is_logged_in ) {
			$ip_hash = idnoveland_get_visitor_ip_hash();
			update_comment_meta( $comment_id, '_idn_guest_ip_hash', $ip_hash );
			set_transient( 'idn_glimit_' . substr( $ip_hash, 0, 24 ), time() + DAY_IN_SECONDS, DAY_IN_SECONDS );
		} else {
			delete_transient( 'idn_ucmt_cnt_' . $user_id );
		}

		$new_comment = get_comment( $comment_id );

		wp_send_json_success(
			array(
				'comment'     => idnoveland_serialize_comment_item( $new_comment, $voter_key ),
				'guestStatus' => idnoveland_get_guest_limit_status(),
			)
		);
	}

	add_action( 'wp_ajax_idn_forum_react', 'idnoveland_ajax_forum_react' );
	add_action( 'wp_ajax_nopriv_idn_forum_react', 'idnoveland_ajax_forum_react' );
	function idnoveland_ajax_forum_react() {
		$comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
		$type       = isset( $_POST['react_type'] ) ? sanitize_key( wp_unslash( $_POST['react_type'] ) ) : '';
		$emoji_key  = isset( $_POST['emoji_key'] ) ? sanitize_key( wp_unslash( $_POST['emoji_key'] ) ) : '';
		$voter_key  = idnoveland_resolve_voter_key();

		$allowed_emojis = array( 'fire', 'laugh', 'shock', 'sad', 'clap' );

		if ( ! $comment_id || ! get_comment( $comment_id ) ) {
			wp_send_json_error( array( 'message' => 'Komentar tidak ditemukan.' ), 404 );
		}

		$voters = get_comment_meta( $comment_id, '_idn_voters', true );
		if ( ! is_array( $voters ) ) {
			$voters = array();
		}
		if ( ! isset( $voters['up'] ) || ! is_array( $voters['up'] ) ) {
			$voters['up'] = array();
		}
		if ( ! isset( $voters['like'] ) || ! is_array( $voters['like'] ) ) {
			$voters['like'] = array();
		}
		if ( ! isset( $voters['emoji'] ) || ! is_array( $voters['emoji'] ) ) {
			$voters['emoji'] = array();
		}

		if ( $type === 'upvote' ) {
			if ( ! empty( $voters['up'][ $voter_key ] ) ) {
				unset( $voters['up'][ $voter_key ] );
			} else {
				$voters['up'][ $voter_key ] = 1;
			}
		} elseif ( $type === 'like' ) {
			if ( ! empty( $voters['like'][ $voter_key ] ) ) {
				unset( $voters['like'][ $voter_key ] );
			} else {
				$voters['like'][ $voter_key ] = 1;
			}
		} elseif ( $type === 'emoji' && in_array( $emoji_key, $allowed_emojis, true ) ) {
			if ( ! isset( $voters['emoji'][ $emoji_key ] ) || ! is_array( $voters['emoji'][ $emoji_key ] ) ) {
				$voters['emoji'][ $emoji_key ] = array();
			}
			if ( ! empty( $voters['emoji'][ $emoji_key ][ $voter_key ] ) ) {
				unset( $voters['emoji'][ $emoji_key ][ $voter_key ] );
			} else {
				$voters['emoji'][ $emoji_key ][ $voter_key ] = 1;
			}
		} else {
			wp_send_json_error( array( 'message' => 'Jenis reaksi tidak valid.' ), 400 );
		}

		$upvotes    = count( $voters['up'] );
		$likes      = count( $voters['like'] );
		$emoji_cnts = array();
		$my_emojis  = array();

		foreach ( $allowed_emojis as $ek ) {
			$cnt = isset( $voters['emoji'][ $ek ] ) ? count( $voters['emoji'][ $ek ] ) : 0;
			if ( $cnt > 0 ) {
				$emoji_cnts[ $ek ] = $cnt;
			}
			if ( ! empty( $voters['emoji'][ $ek ][ $voter_key ] ) ) {
				$my_emojis[] = $ek;
			}
		}

		update_comment_meta( $comment_id, '_idn_voters', $voters );
		update_comment_meta( $comment_id, '_idn_upvotes', $upvotes );
		update_comment_meta( $comment_id, '_idn_likes', $likes );
		update_comment_meta( $comment_id, '_idn_emoji_counts', $emoji_cnts );

		wp_send_json_success(
			array(
				'upvotes'  => $upvotes,
				'likes'    => $likes,
				'emojis'   => $emoji_cnts,
				'myUp'     => ! empty( $voters['up'][ $voter_key ] ),
				'myLike'   => ! empty( $voters['like'][ $voter_key ] ),
				'myEmojis' => $my_emojis,
			)
		);
	}

	add_action( 'wp_ajax_idn_forum_pin', 'idnoveland_ajax_forum_pin' );
	function idnoveland_ajax_forum_pin() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Hanya admin yang dapat menyematkan komentar.' ), 403 );
		}
		$comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
		if ( ! $comment_id || ! get_comment( $comment_id ) ) {
			wp_send_json_error( array( 'message' => 'Komentar tidak ditemukan.' ), 404 );
		}
		$is_pinned = (int) get_comment_meta( $comment_id, '_idn_pinned', true ) === 1;
		$next      = $is_pinned ? 0 : 1;
		update_comment_meta( $comment_id, '_idn_pinned', $next );
		wp_send_json_success( array( 'pinned' => (bool) $next ) );
	}

	add_action( 'wp_ajax_idn_forum_edit', 'idnoveland_ajax_forum_edit' );
	function idnoveland_ajax_forum_edit() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Silakan masuk untuk mengedit komentar.' ), 403 );
		}
		$comment_id  = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
		$raw_content = isset( $_POST['content'] ) ? trim( wp_unslash( $_POST['content'] ) ) : '';
		$comment     = $comment_id ? get_comment( $comment_id ) : null;

		if ( ! $comment ) {
			wp_send_json_error( array( 'message' => 'Komentar tidak ditemukan.' ), 404 );
		}
		if ( idnoveland_forum_strlen( $raw_content ) < 2 || idnoveland_forum_strlen( $raw_content ) > 2500 ) {
			wp_send_json_error( array( 'message' => 'Panjang komentar harus 2–2.500 karakter.' ), 400 );
		}

		$created_ts = strtotime( $comment->comment_date_gmt . ' UTC' );
		$is_owner   = (int) $comment->user_id === get_current_user_id() && ( time() - $created_ts ) <= 15 * MINUTE_IN_SECONDS;
		if ( ! current_user_can( 'manage_options' ) && ! $is_owner ) {
			wp_send_json_error( array( 'message' => 'Batas waktu edit (15 menit) telah berakhir.' ), 403 );
		}

		wp_update_comment(
			array(
				'comment_ID'      => $comment_id,
				'comment_content' => $raw_content,
			)
		);
		update_comment_meta( $comment_id, '_idn_edited_at', current_time( 'mysql', true ) );

		wp_send_json_success(
			array(
				'rawContent'  => $raw_content,
				'htmlContent' => idnoveland_format_forum_comment( $raw_content ),
			)
		);
	}

	add_action( 'wp_ajax_idn_forum_delete', 'idnoveland_ajax_forum_delete' );
	function idnoveland_ajax_forum_delete() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
		}
		$comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
		$comment    = $comment_id ? get_comment( $comment_id ) : null;
		if ( ! $comment ) {
			wp_send_json_error( array( 'message' => 'Komentar tidak ditemukan.' ), 404 );
		}
		if ( ! current_user_can( 'manage_options' ) && (int) $comment->user_id !== get_current_user_id() ) {
			wp_send_json_error( array( 'message' => 'Anda tidak berhak menghapus komentar ini.' ), 403 );
		}
		wp_trash_comment( $comment_id );
		if ( (int) $comment->user_id > 0 ) {
			delete_transient( 'idn_ucmt_cnt_' . (int) $comment->user_id );
		}
		wp_send_json_success( array( 'deleted' => true ) );
	}

	add_action( 'wp_ajax_idn_forum_report', 'idnoveland_ajax_forum_report' );
	add_action( 'wp_ajax_nopriv_idn_forum_report', 'idnoveland_ajax_forum_report' );
	function idnoveland_ajax_forum_report() {
		$comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
		$reason     = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : 'Spoiler tanpa tag / Melanggar aturan';
		$voter_key  = idnoveland_resolve_voter_key();

		if ( ! $comment_id || ! get_comment( $comment_id ) ) {
			wp_send_json_error( array( 'message' => 'Komentar tidak ditemukan.' ), 404 );
		}

		$reporters = get_comment_meta( $comment_id, '_idn_reporters', true );
		if ( ! is_array( $reporters ) ) {
			$reporters = array();
		}
		if ( ! empty( $reporters[ $voter_key ] ) ) {
			wp_send_json_success( array( 'message' => 'Laporan Anda sudah tercatat sebelumnya.' ) );
		}

		$reporters[ $voter_key ] = sanitize_text_field( idnoveland_forum_substr( $reason, 0, 120 ) );
		update_comment_meta( $comment_id, '_idn_reporters', $reporters );
		update_comment_meta( $comment_id, '_idn_report_count', count( $reporters ) );

		wp_send_json_success( array( 'message' => 'Terima kasih, laporan komentar dikirim ke moderator.' ) );
	}

	/* ==========================================================================
	   6. MENU ANTREAN MODERASI LAPORAN DI WP ADMIN -> NOVEL -> MODERASI KOMENTAR
	   ========================================================================== */
	add_action( 'admin_menu', 'idnoveland_forum_moderation_menu' );
	function idnoveland_forum_moderation_menu() {
		$reported = get_comments(
			array(
				'status'     => 'approve',
				'count'      => true,
				'meta_query' => array(
					array(
						'key'     => '_idn_report_count',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		$badge = $reported > 0 ? ' <span class="awaiting-mod count-' . intval( $reported ) . '"><span class="pending-count">' . intval( $reported ) . '</span></span>' : '';

		add_submenu_page(
			'edit.php?post_type=wp-manga',
			'Moderasi Laporan Komentar',
			'Moderasi Komentar' . $badge,
			'edit_posts',
			'idnoveland-comment-reports',
			'idnoveland_render_comment_reports_page'
		);
	}

	function idnoveland_render_comment_reports_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( 'Akses ditolak.' );
		}

		if ( isset( $_GET['idn_mod_act'], $_GET['cid'], $_GET['_wpnonce'] ) ) {
			$cid = absint( $_GET['cid'] );
			$act = sanitize_key( wp_unslash( $_GET['idn_mod_act'] ) );
			if ( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'idn_mod_cmt_' . $cid ) ) {
				if ( $act === 'dismiss' ) {
					delete_comment_meta( $cid, '_idn_report_count' );
					delete_comment_meta( $cid, '_idn_reporters' );
					echo '<div class="updated notice is-dismissible"><p>Laporan diabaikan dan dibersihkan.</p></div>';
				} elseif ( $act === 'wrap_spoiler' ) {
					$c = get_comment( $cid );
					if ( $c && stripos( $c->comment_content, '[spoiler]' ) === false ) {
						wp_update_comment(
							array(
								'comment_ID'      => $cid,
								'comment_content' => '[spoiler]' . trim( $c->comment_content ) . '[/spoiler]',
							)
						);
					}
					delete_comment_meta( $cid, '_idn_report_count' );
					delete_comment_meta( $cid, '_idn_reporters' );
					echo '<div class="updated notice is-dismissible"><p>Komentar otomatis dibungkus tag [spoiler] dan laporan ditutup.</p></div>';
				} elseif ( $act === 'trash' ) {
					wp_trash_comment( $cid );
					echo '<div class="updated notice is-dismissible"><p>Komentar dipindahkan ke sampah.</p></div>';
				}
			}
		}

		$items    = get_comments(
			array(
				'status'     => 'approve',
				'number'     => 50,
				'meta_key'   => '_idn_report_count',
				'orderby'    => 'meta_value_num',
				'order'      => 'DESC',
				'meta_query' => array(
					array(
						'key'     => '_idn_report_count',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		$base_url = admin_url( 'edit.php?post_type=wp-manga&page=idnoveland-comment-reports' );
		?>
		<div class="wrap">
			<h1>Moderasi Laporan Komentar Pembaca</h1>
			<p>Komentar yang dilaporkan oleh pembaca (misalnya spoiler tanpa tag atau spam) akan muncul di sini.</p>
			<table class="widefat striped" style="margin-top:12px;">
				<thead>
					<tr>
						<th>Pengirim</th>
						<th>Isi Komentar</th>
						<th>Novel / Chapter</th>
						<th>Alasan &amp; Jumlah</th>
						<th>Aksi Cepat</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="5">Tidak ada komentar yang dilaporkan saat ini.</td></tr>
					<?php else : ?>
						<?php
						foreach ( $items as $c ) :
							$cnt       = (int) get_comment_meta( $c->comment_ID, '_idn_report_count', true );
							$reporters = get_comment_meta( $c->comment_ID, '_idn_reporters', true );
							$reasons   = is_array( $reporters ) ? implode( ', ', array_unique( array_values( $reporters ) ) ) : '-';
							$chap_t    = get_comment_meta( $c->comment_ID, '_idn_chapter_title', true );
							$chap_u    = get_comment_meta( $c->comment_ID, '_idn_chapter_url', true );
							?>
							<tr>
								<td><strong><?php echo esc_html( $c->comment_author ); ?></strong><br><small><?php echo esc_html( $c->comment_date ); ?></small></td>
								<td><div style="max-width:420px;white-space:pre-wrap;"><?php echo esc_html( $c->comment_content ); ?></div></td>
								<td>
									<strong><?php echo esc_html( get_the_title( $c->comment_post_ID ) ); ?></strong>
									<?php if ( $chap_t ) : ?>
										<br><a href="<?php echo esc_url( $chap_u ? $chap_u : get_permalink( $c->comment_post_ID ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $chap_t ); ?></a>
									<?php endif; ?>
								</td>
								<td><strong><?php echo intval( $cnt ); ?>x</strong> — <?php echo esc_html( $reasons ); ?></td>
								<td>
									<a class="button button-small button-primary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'idn_mod_act' => 'wrap_spoiler', 'cid' => $c->comment_ID ), $base_url ), 'idn_mod_cmt_' . $c->comment_ID ) ); ?>">Bungkus Spoiler</a>
									<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'idn_mod_act' => 'dismiss', 'cid' => $c->comment_ID ), $base_url ), 'idn_mod_cmt_' . $c->comment_ID ) ); ?>">Abaikan</a>
									<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'idn_mod_act' => 'trash', 'cid' => $c->comment_ID ), $base_url ), 'idn_mod_cmt_' . $c->comment_ID ) ); ?>" onclick="return confirm('Hapus komentar ini?');">Hapus</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}