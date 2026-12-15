<?php
/**
 * Idnoveland: Download Novel ke EPUB dengan Cache Database 12 Jam
 * File: madara-child/inc/epub-downloader.php
 * Versi: 1.3.0 (Wajib Login + Syarat Minimal 30 Chapter Dibaca untuk Generate)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IDN_EPUB_DB_VERSION', '1.1.0' );
define( 'IDN_EPUB_CRON_HOOK', 'idn_epub_hourly_cleanup' );
define( 'IDN_EPUB_READ_META_KEY', 'idn_epub_read_ch_ids' );

/* ==========================================================================
   1. UTILITAS TABEL DATABASE, PENGATURAN & SYARAT CHAPTER DIBACA
   ========================================================================== */
function idn_epub_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'idn_epub_cache';
}

function idn_epub_get_settings() {
	$defaults = array(
		'ttl_hours'         => 12,
		'access_mode'       => 'logged_in', // 'logged_in' (wajib login) atau 'all'
		'min_read_chapters' => 30,          // Minimal chapter unik dibaca untuk buka kunci generate
		'include_cover'     => 1,
	);
	$saved = get_option( 'idn_epub_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	$opts = wp_parse_args( $saved, $defaults );
	$opts['ttl_hours']         = max( 1, min( 168, absint( $opts['ttl_hours'] ) ) );
	$opts['access_mode']       = ( $opts['access_mode'] === 'all' ) ? 'all' : 'logged_in';
	$opts['min_read_chapters'] = max( 0, min( 5000, absint( $opts['min_read_chapters'] ) ) );
	$opts['include_cover']     = ! empty( $opts['include_cover'] ) ? 1 : 0;
	return $opts;
}

function idn_epub_get_ttl_seconds() {
	$opts = idn_epub_get_settings();
	return $opts['ttl_hours'] * HOUR_IN_SECONDS;
}

/**
 * Ambil jumlah chapter unik yang sudah dibaca pengguna (tersimpan di user_meta).
 */
function idn_epub_get_user_read_count( $user_id = 0 ) {
	if ( ! $user_id ) {
		$user_id = get_current_user_id();
	}
	if ( ! $user_id ) {
		return 0;
	}
	$ids = get_user_meta( $user_id, IDN_EPUB_READ_META_KEY, true );
	return is_array( $ids ) ? count( $ids ) : 0;
}

/**
 * Evaluasi apakah pengguna sudah memenuhi syarat untuk men-generate EPUB baru.
 */
function idn_epub_check_generate_eligibility( $user_id = 0 ) {
	$opts         = idn_epub_get_settings();
	$min_chapters = (int) $opts['min_read_chapters'];

	if ( ! $user_id ) {
		$user_id = get_current_user_id();
	}

	$read_count = idn_epub_get_user_read_count( $user_id );

	// Admin bebas dari batas minimal baca, atau jika syarat diset 0
	if ( $min_chapters <= 0 || ( $user_id && user_can( $user_id, 'manage_options' ) ) ) {
		return array(
			'allowed'      => true,
			'read_count'   => $read_count,
			'min_chapters' => $min_chapters,
			'remaining'    => 0,
		);
	}

	$remaining = max( 0, $min_chapters - $read_count );

	return array(
		'allowed'      => ( $remaining === 0 ),
		'read_count'   => $read_count,
		'min_chapters' => $min_chapters,
		'remaining'    => $remaining,
	);
}

/**
 * Perekam chapter dibaca di sisi server (khusus pengguna login, tahan LiteSpeed Cache).
 */
add_action( 'wp_ajax_idn_epub_track_read', 'idn_epub_ajax_track_read' );
function idn_epub_ajax_track_read() {
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		wp_send_json_error( array( 'message' => 'Login diperlukan.' ), 401 );
	}

	$novel_id     = isset( $_POST['novel_id'] ) ? absint( $_POST['novel_id'] ) : 0;
	$chapter_slug = isset( $_POST['chapter_slug'] ) ? sanitize_text_field( wp_unslash( $_POST['chapter_slug'] ) ) : '';

	if ( ! $novel_id || $chapter_slug === '' ) {
		wp_send_json_error( array( 'message' => 'Data chapter tidak lengkap.' ), 400 );
	}

	global $wpdb;
	$ch_table = $wpdb->prefix . 'manga_chapters';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) !== $ch_table ) {
		wp_send_json_error( array( 'message' => 'Tabel chapter tidak tersedia.' ), 500 );
	}

	$chapter_id = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT chapter_id FROM {$ch_table} WHERE post_id = %d AND chapter_slug = %s LIMIT 1",
			$novel_id,
			$chapter_slug
		)
	);

	if ( ! $chapter_id ) {
		wp_send_json_error( array( 'message' => 'Chapter tidak ditemukan.' ), 404 );
	}

	$ids = get_user_meta( $user_id, IDN_EPUB_READ_META_KEY, true );
	if ( ! is_array( $ids ) ) {
		$ids = array();
	}

	if ( ! in_array( $chapter_id, $ids, true ) ) {
		$ids[] = $chapter_id;
		// Batasi maks 2000 ID agar user_meta tetap ringan
		if ( count( $ids ) > 2000 ) {
			$ids = array_slice( $ids, -2000 );
		}
		update_user_meta( $user_id, IDN_EPUB_READ_META_KEY, $ids );
	}

	wp_send_json_success(
		array(
			'recorded'  => true,
			'readCount' => count( $ids ),
		)
	);
}

/**
 * Skrip beacon ringan di halaman baca chapter untuk mencatat progres baca ke akun pengguna.
 */
add_action( 'wp_footer', 'idn_epub_render_read_tracker', 98 );
function idn_epub_render_read_tracker() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}

	$novel_id     = get_queried_object_id();
	$chapter_slug = (string) get_query_var( 'chapter' );
	$ajax_url     = admin_url( 'admin-ajax.php' );
	?>
	<script>
	(function () {
		if (!document.querySelector('.reading-content')) return;
		if (!document.body.classList.contains('logged-in')) return;

		var novelId = <?php echo (int) $novel_id; ?>;
		var chSlug = <?php echo wp_json_encode( $chapter_slug ); ?>;

		if (!chSlug) {
			var holder = document.querySelector('.chapters_selectbox_holder');
			if (holder) chSlug = holder.getAttribute('data-chapter') || '';
		}
		if (!chSlug) {
			var parts = window.location.pathname.replace(/\/+$/, '').split('/');
			chSlug = parts[parts.length - 1] || '';
		}
		if (!novelId || !chSlug) return;

		var sessKey = 'idn_epub_tr_' + novelId + '_' + chSlug;
		try {
			if (sessionStorage.getItem(sessKey)) return;
		} catch (e) {}

		setTimeout(function () {
			var body = new URLSearchParams();
			body.append('action', 'idn_epub_track_read');
			body.append('novel_id', String(novelId));
			body.append('chapter_slug', String(chSlug));

			fetch(<?php echo wp_json_encode( $ajax_url ); ?>, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString(),
				credentials: 'same-origin'
			}).then(function (r) {
				if (r.ok) {
					try { sessionStorage.setItem(sessKey, '1'); } catch (e) {}
				}
			}).catch(function () {});
		}, 3000);
	})();
	</script>
	<?php
}

function idn_epub_maybe_install_db() {
	$installed_ver = get_option( 'idn_epub_db_version' );
	if ( $installed_ver === IDN_EPUB_DB_VERSION ) {
		return;
	}

	global $wpdb;
	$table   = idn_epub_table_name();
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		novel_id BIGINT(20) UNSIGNED NOT NULL,
		cache_key VARCHAR(100) NOT NULL,
		novel_title VARCHAR(255) NOT NULL DEFAULT '',
		chapter_count INT(10) UNSIGNED NOT NULL DEFAULT 0,
		file_name VARCHAR(255) NOT NULL DEFAULT '',
		file_size INT(10) UNSIGNED NOT NULL DEFAULT 0,
		epub_data LONGBLOB NOT NULL,
		download_count INT(10) UNSIGNED NOT NULL DEFAULT 0,
		created_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
		expires_at BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		UNIQUE KEY cache_key (cache_key),
		KEY novel_id (novel_id),
		KEY expires_at (expires_at)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	if ( ! empty( $installed_ver ) && version_compare( $installed_ver, IDN_EPUB_DB_VERSION, '<' ) ) {
		$wpdb->query( "TRUNCATE TABLE {$table}" );
	}

	update_option( 'idn_epub_db_version', IDN_EPUB_DB_VERSION );
}
add_action( 'init', 'idn_epub_maybe_install_db', 5 );

/* ==========================================================================
   2. PEMBERSIHAN OTOMATIS CACHE KEDALUWARSA (WP-CRON + LAZY CLEANUP)
   ========================================================================== */
function idn_epub_schedule_cleanup() {
	if ( ! wp_next_scheduled( IDN_EPUB_CRON_HOOK ) ) {
		wp_schedule_event( time() + 300, 'hourly', IDN_EPUB_CRON_HOOK );
	}
}
add_action( 'init', 'idn_epub_schedule_cleanup', 10 );

function idn_epub_cleanup_expired() {
	global $wpdb;
	$table = idn_epub_table_name();
	$now   = time();

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$table} WHERE expires_at <= %d",
			$now
		)
	);
}
add_action( IDN_EPUB_CRON_HOOK, 'idn_epub_cleanup_expired' );

function idn_epub_get_cache_meta( $novel_id ) {
	global $wpdb;
	idn_epub_cleanup_expired();

	$table     = idn_epub_table_name();
	$cache_key = 'novel_' . absint( $novel_id ) . '_full';

	return $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, novel_id, cache_key, novel_title, chapter_count, file_name, file_size, download_count, created_at, expires_at
			 FROM {$table}
			 WHERE cache_key = %s AND expires_at > %d
			 LIMIT 1",
			$cache_key,
			time()
		)
	);
}

function idn_epub_format_bytes( $bytes ) {
	$bytes = (float) $bytes;
	if ( $bytes >= 1048576 ) {
		return number_format( $bytes / 1048576, 2, ',', '.' ) . ' MB';
	}
	if ( $bytes >= 1024 ) {
		return number_format( $bytes / 1024, 1, ',', '.' ) . ' KB';
	}
	return (int) $bytes . ' B';
}

function idn_epub_client_ip_hash() {
	$ip = '';
	if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
	} elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
		$ip    = trim( $parts[0] );
	} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}
	return hash( 'sha256', $ip . '|' . wp_salt( 'auth' ) );
}

/* ==========================================================================
   3. EKSTRAKSI CHAPTER MADARA, DEDUPLIKASI JUDUL & PEMFORMATAN BUKU XHTML
   ========================================================================== */
function idn_epub_extract_sort_number( $text ) {
	if ( preg_match( '/(\d+(?:[\.,]\d+)?)/', (string) $text, $m ) ) {
		return (float) str_replace( ',', '.', $m[1] );
	}
	return null;
}

function idn_epub_get_chapters_ordered( $novel_id ) {
	global $wpdb;
	$novel_id  = absint( $novel_id );
	$ch_table  = $wpdb->prefix . 'manga_chapters';
	$vol_table = $wpdb->prefix . 'manga_volumes';

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) !== $ch_table ) {
		return array();
	}

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT chapter_id, volume_id, chapter_name, chapter_name_extend, chapter_slug
			 FROM {$ch_table}
			 WHERE post_id = %d
			 ORDER BY chapter_id ASC",
			$novel_id
		)
	);

	if ( empty( $rows ) ) {
		return array();
	}

	$vol_order_map = array();
	$distinct_vols = array();
	foreach ( $rows as $r ) {
		$vid = absint( $r->volume_id );
		if ( $vid > 0 ) {
			$distinct_vols[ $vid ] = true;
		}
	}

	if ( count( $distinct_vols ) > 1 && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $vol_table ) ) === $vol_table ) {
		$vols = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT volume_id, volume_name, volume_index FROM {$vol_table} WHERE post_id = %d",
				$novel_id
			)
		);
		if ( is_array( $vols ) ) {
			foreach ( $vols as $v ) {
				$vnum = idn_epub_extract_sort_number( $v->volume_name );
				$vol_order_map[ absint( $v->volume_id ) ] = ( $vnum !== null ) ? $vnum : (float) $v->volume_index;
			}
		}
	}

	usort(
		$rows,
		function ( $a, $b ) use ( $vol_order_map ) {
			if ( ! empty( $vol_order_map ) ) {
				$va = isset( $vol_order_map[ absint( $a->volume_id ) ] ) ? $vol_order_map[ absint( $a->volume_id ) ] : 0;
				$vb = isset( $vol_order_map[ absint( $b->volume_id ) ] ) ? $vol_order_map[ absint( $b->volume_id ) ] : 0;
				if ( $va !== $vb ) {
					return ( $va < $vb ) ? -1 : 1;
				}
			}

			$na = idn_epub_extract_sort_number( $a->chapter_name );
			if ( $na === null ) {
				$na = idn_epub_extract_sort_number( $a->chapter_slug );
			}
			$nb = idn_epub_extract_sort_number( $b->chapter_name );
			if ( $nb === null ) {
				$nb = idn_epub_extract_sort_number( $b->chapter_slug );
			}

			if ( $na !== null && $nb !== null && $na !== $nb ) {
				return ( $na < $nb ) ? -1 : 1;
			}

			return absint( $a->chapter_id ) <=> absint( $b->chapter_id );
		}
	);

	return $rows;
}

function idn_epub_get_chapter_raw_html( $chapter_id ) {
	global $wpdb, $wp_manga_text_type;
	$chapter_id = absint( $chapter_id );
	$html       = '';

	if ( isset( $wp_manga_text_type ) && is_object( $wp_manga_text_type ) && method_exists( $wp_manga_text_type, 'get_chapter_content_post' ) ) {
		$ch_post = $wp_manga_text_type->get_chapter_content_post( $chapter_id );
		if ( $ch_post && ! empty( $ch_post->post_content ) ) {
			$html = (string) $ch_post->post_content;
		}
	}

	if ( $html === '' ) {
		$post_content = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_content FROM {$wpdb->posts}
				 WHERE post_type = 'chapter_text_content'
				   AND post_parent = %d
				   AND post_status NOT IN ('trash', 'auto-draft')
				 ORDER BY ID DESC
				 LIMIT 1",
				$chapter_id
			)
		);
		if ( is_string( $post_content ) && trim( $post_content ) !== '' ) {
			$html = $post_content;
		}
	}

	if ( $html === '' ) {
		$data_table = $wpdb->prefix . 'manga_chapters_data';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $data_table ) ) === $data_table ) {
			$raw_data = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT data FROM {$data_table} WHERE chapter_id = %d ORDER BY link_id DESC LIMIT 1",
					$chapter_id
				)
			);
			if ( is_string( $raw_data ) && trim( $raw_data ) !== '' ) {
				$unser = maybe_unserialize( $raw_data );
				if ( is_string( $unser ) ) {
					$html = $unser;
				} elseif ( is_array( $unser ) ) {
					$parts = array();
					foreach ( $unser as $val ) {
						if ( is_string( $val ) && strpos( $val, 'http' ) !== 0 ) {
							$parts[] = $val;
						}
					}
					$html = implode( "\n\n", $parts );
				}
			}
		}
	}

	return trim( $html );
}

function idn_epub_normalize_ws( $text ) {
	$text = str_replace( "\xC2\xA0", ' ', (string) $text );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

function idn_epub_split_label_and_subtitle( $text ) {
	$text = idn_epub_normalize_ws( $text );
	if ( $text === '' ) {
		return array( '', '' );
	}

	if ( preg_match( '/^((?:chapter|bab|ch\.?|bagian)\s*\d+(?:[\.,]\d+)?|prolog(?:ue)?|epilog(?:ue)?|interlude|side\s*story(?:\s*\d+)?|extra(?:\s*\d+)?)\s*[:\-–—\|]\s*(.+)$/iu', $text, $m ) ) {
		return array( trim( $m[1] ), trim( $m[2] ) );
	}

	if ( preg_match( '/^((?:chapter|bab|ch\.?|bagian)\s*\d+(?:[\.,]\d+)?)\s*[\(\[]\s*(.+?)\s*[\)\]]$/iu', $text, $m ) ) {
		return array( trim( $m[1] ), trim( $m[2] ) );
	}

	if ( preg_match( '/^((?:chapter|bab|ch\.?|bagian)\s*\d+(?:[\.,]\d+)?|prolog(?:ue)?|epilog(?:ue)?|interlude|side\s*story(?:\s*\d+)?|extra(?:\s*\d+)?)$/iu', $text, $m ) ) {
		return array( trim( $m[1] ), '' );
	}

	return array( '', $text );
}

function idn_epub_resolve_chapter_header( $meta_name, $meta_ext, $extracted_heading, $fallback_index ) {
	$meta_name         = idn_epub_normalize_ws( $meta_name );
	$meta_ext          = ltrim( idn_epub_normalize_ws( $meta_ext ), '-–—:| ' );
	$extracted_heading = idn_epub_normalize_ws( $extracted_heading );

	list( $meta_kicker, $meta_sub ) = idn_epub_split_label_and_subtitle( $meta_name );
	if ( $meta_sub === '' && $meta_ext !== '' ) {
		$meta_sub = $meta_ext;
	}

	$kicker   = $meta_kicker;
	$subtitle = $meta_sub;

	if ( $extracted_heading !== '' ) {
		list( $ext_kicker, $ext_sub ) = idn_epub_split_label_and_subtitle( $extracted_heading );

		if ( $ext_kicker !== '' && $ext_sub !== '' ) {
			$kicker   = $ext_kicker;
			$subtitle = $ext_sub;
		} elseif ( $ext_sub !== '' ) {
			if ( $subtitle === '' || mb_strlen( $ext_sub ) > mb_strlen( $subtitle ) ) {
				$subtitle = $ext_sub;
			}
			if ( $kicker === '' && $meta_name !== '' && strcasecmp( $meta_name, $ext_sub ) !== 0 ) {
				$kicker = $meta_name;
			}
		} elseif ( $ext_kicker !== '' && $kicker === '' ) {
			$kicker = $ext_kicker;
		}
	}

	if ( $kicker === '' && $subtitle === '' ) {
		$subtitle = 'Chapter ' . absint( $fallback_index );
	} elseif ( $subtitle === '' ) {
		$subtitle = $kicker;
		$kicker   = '';
	}

	if ( $kicker !== '' && strcasecmp( $kicker, $subtitle ) === 0 ) {
		$kicker = '';
	}

	$toc_title = ( $kicker !== '' ) ? ( $kicker . ': ' . $subtitle ) : $subtitle;

	return array(
		'kicker'    => $kicker,
		'subtitle'  => $subtitle,
		'toc_title' => $toc_title,
	);
}

function idn_epub_process_chapter_html( $html, $meta_name = '', $meta_ext = '', $fallback_index = 1, $extract_heading = true ) {
	$html = strip_shortcodes( (string) $html );
	$html = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $html );

	if ( stripos( $html, '<p' ) === false && stripos( $html, '<div' ) === false ) {
		$html = wpautop( $html );
	}

	$extracted_heading = '';

	if ( ! class_exists( 'DOMDocument' ) ) {
		$clean = wp_strip_all_tags( $html );
		$lines = preg_split( '/\R{2,}/', trim( $clean ) );
		$out   = '';
		$first = true;
		foreach ( $lines as $line ) {
			$line = idn_epub_normalize_ws( $line );
			if ( $line === '' ) {
				continue;
			}
			$cls   = $first ? ' class="idn-no-indent"' : '';
			$first = false;
			$out  .= '<p' . $cls . '>' . htmlspecialchars( $line, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . "</p>\n";
		}
		$header = idn_epub_resolve_chapter_header( $meta_name, $meta_ext, '', $fallback_index );
		return array(
			'kicker'    => $header['kicker'],
			'subtitle'  => $header['subtitle'],
			'toc_title' => $header['toc_title'],
			'xhtml'     => ( $out !== '' ) ? $out : '<p class="idn-no-indent">(Isi chapter belum tersedia)</p>',
		);
	}

	$prev_err = libxml_use_internal_errors( true );
	$dom      = new DOMDocument( '1.0', 'UTF-8' );
	$wrapped  = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"/></head><body>' . $html . '</body></html>';
	$dom->loadHTML( $wrapped, LIBXML_NOWARNING | LIBXML_NOERROR );

	$remove_tags = array( 'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'noscript', 'img', 'svg', 'audio', 'video' );
	foreach ( $remove_tags as $tag ) {
		$nodes = $dom->getElementsByTagName( $tag );
		for ( $i = $nodes->length - 1; $i >= 0; $i-- ) {
			$node = $nodes->item( $i );
			if ( $node && $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
	}

	$xpath = new DOMXPath( $dom );
	foreach ( $xpath->query( '//*' ) as $el ) {
		if ( ! $el instanceof DOMElement || ! $el->hasAttributes() ) {
			continue;
		}
		$to_remove = array();
		foreach ( $el->attributes as $attr ) {
			$name = strtolower( $attr->nodeName );
			if ( $el->tagName === 'a' && $name === 'href' ) {
				$val = trim( $attr->nodeValue );
				if ( stripos( $val, 'javascript:' ) === 0 ) {
					$to_remove[] = $attr->nodeName;
				}
				continue;
			}
			$to_remove[] = $attr->nodeName;
		}
		foreach ( $to_remove as $attr_name ) {
			$el->removeAttribute( $attr_name );
		}
	}

	$body = $dom->getElementsByTagName( 'body' )->item( 0 );

	if ( $body ) {
		$children = array();
		foreach ( $body->childNodes as $c ) {
			$children[] = $c;
		}

		$scene_glyph = html_entity_decode( '✦&#160;&#160;✦&#160;&#160;✦', ENT_QUOTES, 'UTF-8' );
		foreach ( $children as $node ) {
			if ( $node->nodeType === XML_TEXT_NODE ) {
				if ( idn_epub_normalize_ws( $node->nodeValue ) === '' ) {
					$body->removeChild( $node );
				}
				continue;
			}

			if ( ! $node instanceof DOMElement ) {
				continue;
			}

			$tag = strtolower( $node->tagName );

			if ( $tag === 'hr' ) {
				$sb = $dom->createElement( 'div', $scene_glyph );
				$sb->setAttribute( 'class', 'idn-scene-break' );
				$body->replaceChild( $sb, $node );
				continue;
			}

			$txt = idn_epub_normalize_ws( $node->textContent );

			if ( $txt === '' && in_array( $tag, array( 'p', 'div', 'span', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
				$body->removeChild( $node );
				continue;
			}

			if ( in_array( $tag, array( 'p', 'div' ), true ) && preg_match( '/^[\*\-\—\–\_\~\=\•\✦\✧\◆\◇\s]{2,20}$/u', $txt ) ) {
				$sb = $dom->createElement( 'div', $scene_glyph );
				$sb->setAttribute( 'class', 'idn-scene-break' );
				$body->replaceChild( $sb, $node );
			}
		}

		if ( $extract_heading ) {
			$first_el = null;
			foreach ( $body->childNodes as $c ) {
				if ( $c instanceof DOMElement ) {
					$first_el = $c;
					break;
				}
			}

			if ( $first_el ) {
				$ftag  = strtolower( $first_el->tagName );
				$ftext = idn_epub_normalize_ws( $first_el->textContent );
				$f_len = mb_strlen( $ftext );

				$is_heading_tag   = in_array( $ftag, array( 'h1', 'h2', 'h3', 'h4' ), true );
				$matches_ch_label = ( $f_len > 0 && $f_len <= 140 ) && (
					preg_match( '/^(?:chapter|bab|ch\.?|bagian|prolog(?:ue)?|epilog(?:ue)?|interlude|side\s*story|extra)\b/iu', $ftext ) ||
					( $meta_name !== '' && strcasecmp( $ftext, idn_epub_normalize_ws( $meta_name ) ) === 0 )
				);

				if ( $is_heading_tag || ( in_array( $ftag, array( 'p', 'div' ), true ) && $matches_ch_label ) ) {
					$extracted_heading = $ftext;
					$body->removeChild( $first_el );

					list( $k1, $s1 ) = idn_epub_split_label_and_subtitle( $extracted_heading );
					if ( $k1 !== '' && $s1 === '' ) {
						$second_el = null;
						foreach ( $body->childNodes as $c ) {
							if ( $c instanceof DOMElement ) {
								$second_el = $c;
								break;
							}
						}
						if ( $second_el && in_array( strtolower( $second_el->tagName ), array( 'h1', 'h2', 'h3', 'h4' ), true ) ) {
							$stext = idn_epub_normalize_ws( $second_el->textContent );
							if ( $stext !== '' && mb_strlen( $stext ) <= 140 ) {
								$extracted_heading = $k1 . ': ' . $stext;
								$body->removeChild( $second_el );
							}
						}
					}
				}
			}
		}

		$need_no_indent = true;
		foreach ( $body->childNodes as $c ) {
			if ( ! $c instanceof DOMElement ) {
				continue;
			}
			$tag = strtolower( $c->tagName );
			$cls = $c->getAttribute( 'class' );

			if ( $cls === 'idn-scene-break' || in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote' ), true ) ) {
				$need_no_indent = true;
				continue;
			}

			if ( $tag === 'p' ) {
				if ( $need_no_indent ) {
					$c->setAttribute( 'class', 'idn-no-indent' );
					$need_no_indent = false;
				}
			} else {
				$need_no_indent = false;
			}
		}
	}

	$out = '';
	if ( $body ) {
		foreach ( $body->childNodes as $child ) {
			$out .= $dom->saveXML( $child ) . "\n";
		}
	}

	libxml_clear_errors();
	libxml_use_internal_errors( $prev_err );

	$out    = trim( $out );
	$header = idn_epub_resolve_chapter_header( $meta_name, $meta_ext, $extracted_heading, $fallback_index );

	return array(
		'kicker'    => $header['kicker'],
		'subtitle'  => $header['subtitle'],
		'toc_title' => $header['toc_title'],
		'xhtml'     => ( $out !== '' ) ? $out : '<p class="idn-no-indent">(Isi chapter belum tersedia)</p>',
	);
}

function idn_epub_xml_esc( $str ) {
	$str = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $str );
	return htmlspecialchars( $str, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

function idn_epub_prepare_cover_jpeg( $novel_id ) {
	$opts = idn_epub_get_settings();
	if ( empty( $opts['include_cover'] ) ) {
		return null;
	}

	$thumb_id = get_post_thumbnail_id( $novel_id );
	if ( ! $thumb_id ) {
		return null;
	}

	$file_path = get_attached_file( $thumb_id );
	if ( ! $file_path || ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
		return null;
	}

	$raw = @file_get_contents( $file_path );
	if ( ! $raw ) {
		return null;
	}

	if ( function_exists( 'imagecreatefromstring' ) && function_exists( 'imagejpeg' ) ) {
		$src = @imagecreatefromstring( $raw );
		if ( $src ) {
			$orig_w = imagesx( $src );
			$orig_h = imagesy( $src );
			$max_w  = 600;

			if ( $orig_w > $max_w && $orig_w > 0 ) {
				$new_w = $max_w;
				$new_h = max( 1, (int) round( ( $orig_h / $orig_w ) * $new_w ) );
			} else {
				$new_w = $orig_w;
				$new_h = $orig_h;
			}

			$dst = imagecreatetruecolor( $new_w, $new_h );
			$bg  = imagecolorallocate( $dst, 255, 255, 255 );
			imagefill( $dst, 0, 0, $bg );
			imagecopyresampled( $dst, $src, 0, 0, 0, 0, $new_w, $new_h, $orig_w, $orig_h );

			ob_start();
			imagejpeg( $dst, null, 80 );
			$jpeg_bytes = ob_get_clean();

			imagedestroy( $src );
			imagedestroy( $dst );

			if ( ! empty( $jpeg_bytes ) ) {
				return array(
					'bytes' => $jpeg_bytes,
					'mime'  => 'image/jpeg',
					'ext'   => 'jpg',
				);
			}
		}
	}

	if ( strlen( $raw ) <= 1572864 ) {
		$mime = wp_check_filetype( $file_path );
		if ( in_array( $mime['type'], array( 'image/jpeg', 'image/png' ), true ) ) {
			return array(
				'bytes' => $raw,
				'mime'  => $mime['type'],
				'ext'   => ( $mime['type'] === 'image/png' ) ? 'png' : 'jpg',
			);
		}
	}

	return null;
}

/* ==========================================================================
   4. MESIN PEMBUAT FILE EPUB (EPUB 2/3 HYBRID VALID & TIPOGRAFI BUKU)
   ========================================================================== */
function idn_epub_build_binary( $novel_id ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error( 'no_zip', 'Ekstensi PHP ZipArchive belum aktif di server hosting Anda.' );
	}

	$post = get_post( $novel_id );
	if ( ! $post || $post->post_type !== 'wp-manga' || $post->post_status !== 'publish' ) {
		return new WP_Error( 'invalid_novel', 'Novel tidak ditemukan.' );
	}

	$chapters_raw = idn_epub_get_chapters_ordered( $novel_id );
	if ( empty( $chapters_raw ) ) {
		return new WP_Error( 'no_chapters', 'Novel ini belum memiliki chapter untuk dijadikan EPUB.' );
	}

	$chapters = array();
	foreach ( $chapters_raw as $ch ) {
		$raw_html = idn_epub_get_chapter_raw_html( $ch->chapter_id );
		if ( $raw_html === '' ) {
			continue;
		}
		$chapters[] = idn_epub_process_chapter_html(
			$raw_html,
			(string) $ch->chapter_name,
			(string) $ch->chapter_name_extend,
			count( $chapters ) + 1,
			true
		);
	}

	if ( empty( $chapters ) ) {
		return new WP_Error( 'no_text_chapters', 'Isi teks chapter tidak ditemukan (fitur EPUB hanya mendukung novel teks).' );
	}

	$novel_title = html_entity_decode( get_the_title( $novel_id ), ENT_QUOTES, 'UTF-8' );
	$novel_slug  = sanitize_title( $post->post_name ?: $novel_title );
	$novel_url   = get_permalink( $novel_id );
	$site_name   = get_bloginfo( 'name' ) ?: 'Idnoveland';
	$book_uuid   = 'urn:uuid:' . wp_generate_uuid4();
	$now_iso     = gmdate( 'Y-m-d\TH:i:s\Z' );

	$author_terms = wp_get_post_terms( $novel_id, 'wp-manga-author', array( 'fields' => 'names' ) );
	$author_name  = ( ! is_wp_error( $author_terms ) && ! empty( $author_terms ) ) ? implode( ', ', $author_terms ) : $site_name;

	$genre_terms = wp_get_post_terms( $novel_id, 'wp-manga-genre', array( 'fields' => 'names' ) );
	$genres_str  = ( ! is_wp_error( $genre_terms ) && ! empty( $genre_terms ) ) ? implode( ', ', $genre_terms ) : '-';

	$status_raw   = (string) get_post_meta( $novel_id, '_wp_manga_status', true );
	$status_label = ( $status_raw === 'end' ) ? 'Tamat' : ( ( $status_raw === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );

	$synopsis_raw       = trim( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) );
	$synopsis_processed = idn_epub_process_chapter_html( $post->post_content, '', '', 1, false );
	$cover              = idn_epub_prepare_cover_jpeg( $novel_id );

	$tmp_file = wp_tempnam( 'idn-epub-' . $novel_id );
	if ( ! $tmp_file ) {
		return new WP_Error( 'tmp_fail', 'Gagal membuat berkas sementara di server.' );
	}
	@unlink( $tmp_file );

	$zip = new ZipArchive();
	if ( $zip->open( $tmp_file, ZipArchive::CREATE | ZipArchive::OVERWRITE ) !== true ) {
		return new WP_Error( 'zip_open_fail', 'Gagal membuka arsip EPUB.' );
	}

	$zip->addFromString( 'mimetype', 'application/epub+zip' );
	if ( method_exists( $zip, 'setCompressionName' ) ) {
		$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
	}

	$container_xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">' . "\n"
		. '  <rootfiles>' . "\n"
		. '    <rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/>' . "\n"
		. '  </rootfiles>' . "\n"
		. '</container>';
	$zip->addFromString( 'META-INF/container.xml', $container_xml );

	$epub_css = "body {\n"
		. "  margin: 0;\n"
		. "  padding: 0;\n"
		. "  line-height: 1.68;\n"
		. "}\n"
		. "p {\n"
		. "  margin: 0 0 0.55em 0;\n"
		. "  text-indent: 1.5em;\n"
		. "  text-align: justify;\n"
		. "  line-height: 1.68;\n"
		. "  orphans: 2;\n"
		. "  widows: 2;\n"
		. "}\n"
		. "p.idn-no-indent {\n"
		. "  text-indent: 0;\n"
		. "}\n"
		. "h1, h2, h3, h4 {\n"
		. "  text-align: center;\n"
		. "  line-height: 1.35;\n"
		. "  font-weight: 700;\n"
		. "  margin: 1.2em 0 0.65em 0;\n"
		. "  page-break-after: avoid;\n"
		. "  break-after: avoid;\n"
		. "}\n"
		. "h3, h4 { font-size: 1.1em; }\n"
		. "blockquote {\n"
		. "  margin: 1em 1.1em;\n"
		. "  padding: 0.1em 0 0.1em 0.9em;\n"
		. "  border-left: 2px solid currentColor;\n"
		. "  font-style: italic;\n"
		. "}\n"
		. "blockquote p { text-indent: 0; }\n"
		. ".idn-cover-wrap {\n"
		. "  text-align: center;\n"
		. "  margin: 0;\n"
		. "  padding: 0;\n"
		. "}\n"
		. ".idn-cover-wrap img {\n"
		. "  max-width: 100%;\n"
		. "  max-height: 95vh;\n"
		. "  height: auto;\n"
		. "}\n"
		. ".idn-titlepage {\n"
		. "  margin-top: 1.2em;\n"
		. "}\n"
		. ".idn-book-header {\n"
		. "  text-align: center;\n"
		. "  margin-bottom: 1.5em;\n"
		. "}\n"
		. ".idn-book-title {\n"
		. "  font-size: 1.55em;\n"
		. "  line-height: 1.3;\n"
		. "  margin: 0 0 0.45em 0;\n"
		. "  text-align: center;\n"
		. "}\n"
		. ".idn-book-author {\n"
		. "  font-size: 0.95em;\n"
		. "  opacity: 0.78;\n"
		. "  margin: 0;\n"
		. "  text-align: center;\n"
		. "  text-indent: 0;\n"
		. "}\n"
		. ".idn-meta {\n"
		. "  font-size: 0.88em;\n"
		. "  margin: 1.2em 0 1.5em 0;\n"
		. "  padding: 0.8em 0;\n"
		. "  border-top: 1px solid currentColor;\n"
		. "  border-bottom: 1px solid currentColor;\n"
		. "  opacity: 0.85;\n"
		. "}\n"
		. ".idn-meta p {\n"
		. "  margin: 0.25em 0;\n"
		. "  text-indent: 0;\n"
		. "  text-align: left;\n"
		. "  line-height: 1.5;\n"
		. "}\n"
		. ".idn-synopsis-title {\n"
		. "  font-size: 0.92em;\n"
		. "  letter-spacing: 0.14em;\n"
		. "  text-transform: uppercase;\n"
		. "  opacity: 0.75;\n"
		. "  margin: 1.2em 0 0.7em 0;\n"
		. "  text-align: center;\n"
		. "}\n"
		. ".idn-ch-header {\n"
		. "  text-align: center;\n"
		. "  margin: 1.2em 0 1.8em 0;\n"
		. "  padding: 0 0.4em;\n"
		. "  page-break-after: avoid;\n"
		. "  break-after: avoid;\n"
		. "}\n"
		. ".idn-ch-kicker {\n"
		. "  font-size: 0.8em;\n"
		. "  font-weight: 600;\n"
		. "  letter-spacing: 0.16em;\n"
		. "  text-transform: uppercase;\n"
		. "  opacity: 0.68;\n"
		. "  margin: 0 0 0.45em 0;\n"
		. "  text-indent: 0;\n"
		. "  text-align: center;\n"
		. "}\n"
		. ".idn-ch-title {\n"
		. "  font-size: 1.3em;\n"
		. "  font-weight: 700;\n"
		. "  line-height: 1.35;\n"
		. "  margin: 0;\n"
		. "  text-align: center;\n"
		. "}\n"
		. ".idn-ch-ornament {\n"
		. "  margin: 0.9em 0 0 0;\n"
		. "  font-size: 0.82em;\n"
		. "  letter-spacing: 0.28em;\n"
		. "  opacity: 0.5;\n"
		. "  text-align: center;\n"
		. "  text-indent: 0;\n"
		. "}\n"
		. ".idn-scene-break {\n"
		. "  text-align: center;\n"
		. "  text-indent: 0;\n"
		. "  margin: 1.4em 0;\n"
		. "  font-size: 0.82em;\n"
		. "  letter-spacing: 0.25em;\n"
		. "  opacity: 0.58;\n"
		. "  page-break-inside: avoid;\n"
		. "}\n"
		. ".idn-footer-note {\n"
		. "  margin-top: 2.2em;\n"
		. "  padding-top: 0.8em;\n"
		. "  text-align: center;\n"
		. "  text-indent: 0;\n"
		. "  font-size: 0.78em;\n"
		. "  letter-spacing: 0.08em;\n"
		. "  opacity: 0.5;\n"
		. "}\n";
	$zip->addFromString( 'OEBPS/styles.css', $epub_css );

	$manifest_items = array(
		'<item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>',
		'<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>',
		'<item id="css" href="styles.css" media-type="text/css"/>',
	);
	$spine_items = array();
	$nav_links   = array();
	$ncx_points  = array();
	$play_order  = 1;

	if ( $cover ) {
		$cover_href = 'images/cover.' . $cover['ext'];
		$zip->addFromString( 'OEBPS/' . $cover_href, $cover['bytes'] );

		$cover_xhtml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<!DOCTYPE html>' . "\n"
			. '<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="id" lang="id">' . "\n"
			. '<head><meta charset="UTF-8"/><title>Sampul</title><link rel="stylesheet" type="text/css" href="styles.css"/></head>' . "\n"
			. '<body><div class="idn-cover-wrap"><img src="' . idn_epub_xml_esc( $cover_href ) . '" alt="' . idn_epub_xml_esc( $novel_title ) . '"/></div></body>' . "\n"
			. '</html>';
		$zip->addFromString( 'OEBPS/cover.xhtml', $cover_xhtml );

		$manifest_items[] = '<item id="cover-image" href="' . idn_epub_xml_esc( $cover_href ) . '" media-type="' . idn_epub_xml_esc( $cover['mime'] ) . '" properties="cover-image"/>';
		$manifest_items[] = '<item id="cover-page" href="cover.xhtml" media-type="application/xhtml+xml"/>';
		$spine_items[]    = '<itemref idref="cover-page"/>';
	}

	$generated_date_id = wp_date( 'j F Y, H:i' ) . ' WIB';
	$titlepage_xhtml   = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<!DOCTYPE html>' . "\n"
		. '<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="id" lang="id">' . "\n"
		. '<head><meta charset="UTF-8"/><title>' . idn_epub_xml_esc( $novel_title ) . '</title><link rel="stylesheet" type="text/css" href="styles.css"/></head>' . "\n"
		. '<body>' . "\n"
		. '<div class="idn-titlepage">' . "\n"
		. '  <div class="idn-book-header">' . "\n"
		. '    <h1 class="idn-book-title">' . idn_epub_xml_esc( $novel_title ) . '</h1>' . "\n"
		. '    <p class="idn-book-author">' . idn_epub_xml_esc( $author_name ) . '</p>' . "\n"
		. '  </div>' . "\n"
		. '  <div class="idn-meta">' . "\n"
		. '    <p><strong>Status:</strong> ' . idn_epub_xml_esc( $status_label ) . '</p>' . "\n"
		. '    <p><strong>Genre:</strong> ' . idn_epub_xml_esc( $genres_str ) . '</p>' . "\n"
		. '    <p><strong>Total Chapter:</strong> ' . count( $chapters ) . ' Chapter</p>' . "\n"
		. '    <p><strong>Sumber:</strong> ' . idn_epub_xml_esc( $site_name . ' (' . $novel_url . ')' ) . '</p>' . "\n"
		. '    <p><strong>Disusun pada:</strong> ' . idn_epub_xml_esc( $generated_date_id ) . '</p>' . "\n"
		. '  </div>' . "\n"
		. ( $synopsis_raw !== '' ? '  <h2 class="idn-synopsis-title">Sinopsis</h2>' . "\n" . $synopsis_processed['xhtml'] . "\n" : '' )
		. '</div>' . "\n"
		. '</body></html>';
	$zip->addFromString( 'OEBPS/titlepage.xhtml', $titlepage_xhtml );

	$manifest_items[] = '<item id="titlepage" href="titlepage.xhtml" media-type="application/xhtml+xml"/>';
	$spine_items[]    = '<itemref idref="titlepage"/>';
	$nav_links[]      = '<li><a href="titlepage.xhtml">Informasi Novel</a></li>';
	$ncx_points[]     = '<navPoint id="navPoint-' . $play_order . '" playOrder="' . $play_order . '"><navLabel><text>Informasi Novel</text></navLabel><content src="titlepage.xhtml"/></navPoint>';
	$play_order++;

	foreach ( $chapters as $idx => $ch_data ) {
		$num       = $idx + 1;
		$ch_id     = sprintf( 'ch_%04d', $num );
		$ch_href   = $ch_id . '.xhtml';
		$kicker    = $ch_data['kicker'];
		$subtitle  = $ch_data['subtitle'];
		$toc_title = $ch_data['toc_title'];

		$header_block = '<div class="idn-ch-header">' . "\n"
			. ( $kicker !== '' ? '  <p class="idn-ch-kicker">' . idn_epub_xml_esc( $kicker ) . "</p>\n" : '' )
			. '  <h1 class="idn-ch-title">' . idn_epub_xml_esc( $subtitle ) . "</h1>\n"
			. '  <p class="idn-ch-ornament">— ✦ —</p>' . "\n"
			. '</div>';

		$ch_xhtml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<!DOCTYPE html>' . "\n"
			. '<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="id" lang="id">' . "\n"
			. '<head><meta charset="UTF-8"/><title>' . idn_epub_xml_esc( $toc_title ) . '</title><link rel="stylesheet" type="text/css" href="styles.css"/></head>' . "\n"
			. '<body>' . "\n"
			. $header_block . "\n"
			. $ch_data['xhtml'] . "\n"
			. '<p class="idn-footer-note">— ' . idn_epub_xml_esc( $site_name ) . ' —</p>' . "\n"
			. '</body></html>';

		$zip->addFromString( 'OEBPS/' . $ch_href, $ch_xhtml );

		$manifest_items[] = '<item id="' . $ch_id . '" href="' . $ch_href . '" media-type="application/xhtml+xml"/>';
		$spine_items[]    = '<itemref idref="' . $ch_id . '"/>';
		$nav_links[]      = '<li><a href="' . $ch_href . '">' . idn_epub_xml_esc( $toc_title ) . '</a></li>';
		$ncx_points[]     = '<navPoint id="navPoint-' . $play_order . '" playOrder="' . $play_order . '"><navLabel><text>' . idn_epub_xml_esc( $toc_title ) . '</text></navLabel><content src="' . $ch_href . '"/></navPoint>';
		$play_order++;
	}

	$nav_xhtml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<!DOCTYPE html>' . "\n"
		. '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="id" lang="id">' . "\n"
		. '<head><meta charset="UTF-8"/><title>Daftar Isi</title><link rel="stylesheet" type="text/css" href="styles.css"/></head>' . "\n"
		. '<body><nav epub:type="toc" id="toc"><h1>Daftar Isi</h1><ol>' . "\n"
		. implode( "\n", $nav_links ) . "\n"
		. '</ol></nav></body></html>';
	$zip->addFromString( 'OEBPS/nav.xhtml', $nav_xhtml );

	$toc_ncx = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1">' . "\n"
		. '  <head>' . "\n"
		. '    <meta name="dtb:uid" content="' . idn_epub_xml_esc( $book_uuid ) . '"/>' . "\n"
		. '    <meta name="dtb:depth" content="1"/>' . "\n"
		. '    <meta name="dtb:totalPageCount" content="0"/>' . "\n"
		. '    <meta name="dtb:maxPageNumber" content="0"/>' . "\n"
		. '  </head>' . "\n"
		. '  <docTitle><text>' . idn_epub_xml_esc( $novel_title ) . '</text></docTitle>' . "\n"
		. '  <navMap>' . "\n    " . implode( "\n    ", $ncx_points ) . "\n  </navMap>" . "\n"
		. '</ncx>';
	$zip->addFromString( 'OEBPS/toc.ncx', $toc_ncx );

	$cover_meta  = $cover ? '<meta name="cover" content="cover-image"/>' : '';
	$content_opf = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
		. '<package xmlns="http://www.idpf.org/opf" version="3.0" unique-identifier="BookId" xml:lang="id">' . "\n"
		. '  <metadata xmlns:dc="http://purl.org/dc/elements/1.1/">' . "\n"
		. '    <dc:identifier id="BookId">' . idn_epub_xml_esc( $book_uuid ) . '</dc:identifier>' . "\n"
		. '    <dc:title>' . idn_epub_xml_esc( $novel_title ) . '</dc:title>' . "\n"
		. '    <dc:creator>' . idn_epub_xml_esc( $author_name ) . '</dc:creator>' . "\n"
		. '    <dc:publisher>' . idn_epub_xml_esc( $site_name ) . '</dc:publisher>' . "\n"
		. '    <dc:language>id</dc:language>' . "\n"
		. '    <dc:description>' . idn_epub_xml_esc( wp_trim_words( $synopsis_raw, 80, '...' ) ) . '</dc:description>' . "\n"
		. '    <meta property="dcterms:modified">' . $now_iso . '</meta>' . "\n"
		. '    ' . $cover_meta . "\n"
		. '  </metadata>' . "\n"
		. '  <manifest>' . "\n    " . implode( "\n    ", $manifest_items ) . "\n  </manifest>" . "\n"
		. '  <spine toc="ncx">' . "\n    " . implode( "\n    ", $spine_items ) . "\n  </spine>" . "\n"
		. '</package>';
	$zip->addFromString( 'OEBPS/content.opf', $content_opf );

	$zip->close();

	$binary = @file_get_contents( $tmp_file );
	@unlink( $tmp_file );

	if ( ! $binary ) {
		return new WP_Error( 'read_fail', 'Gagal membaca hasil berkas EPUB.' );
	}

	return array(
		'novel_title'   => $novel_title,
		'file_name'     => $novel_slug . '-idnoveland.epub',
		'chapter_count' => count( $chapters ),
		'file_size'     => strlen( $binary ),
		'binary'        => $binary,
	);
}

/* ==========================================================================
   5. ENDPOINT AJAX: CEK STATUS CACHE, GENERATE KE DB & DOWNLOAD
   ========================================================================== */
function idn_epub_format_cache_response( $row, $from_cache = true ) {
	$now       = time();
	$remaining = max( 0, (int) $row->expires_at - $now );
	$novel_id  = absint( $row->novel_id );
	$dl_url    = add_query_arg(
		array(
			'action'   => 'idn_epub_download',
			'novel_id' => $novel_id,
		),
		admin_url( 'admin-ajax.php' )
	);

	return array(
		'status'        => 'ready',
		'fromCache'     => (bool) $from_cache,
		'novelId'       => $novel_id,
		'novelTitle'    => (string) $row->novel_title,
		'fileName'      => (string) $row->file_name,
		'chapterCount'  => (int) $row->chapter_count,
		'fileSize'      => (int) $row->file_size,
		'fileSizeText'  => idn_epub_format_bytes( $row->file_size ),
		'downloadCount' => (int) $row->download_count,
		'createdAt'     => (int) $row->created_at,
		'expiresAt'     => (int) $row->expires_at,
		'remainingSec'  => $remaining,
		'downloadUrl'   => $dl_url,
	);
}

add_action( 'wp_ajax_idn_epub_status', 'idn_epub_ajax_status' );
add_action( 'wp_ajax_nopriv_idn_epub_status', 'idn_epub_ajax_status' );
function idn_epub_ajax_status() {
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );

	$novel_id = isset( $_REQUEST['novel_id'] ) ? absint( $_REQUEST['novel_id'] ) : 0;
	if ( ! $novel_id || get_post_type( $novel_id ) !== 'wp-manga' || get_post_status( $novel_id ) !== 'publish' ) {
		wp_send_json_error( array( 'message' => 'Novel tidak ditemukan.' ), 404 );
	}

	$opts = idn_epub_get_settings();
	if ( $opts['access_mode'] === 'logged_in' && ! is_user_logged_in() ) {
		wp_send_json_success(
			array(
				'status'     => 'login_required',
				'ttlHours'   => $opts['ttl_hours'],
				'novelTitle' => html_entity_decode( get_the_title( $novel_id ), ENT_QUOTES, 'UTF-8' ),
			)
		);
	}

	// Jika cache EPUB sudah tersedia, pengguna login bisa langsung mengunduh
	$cached = idn_epub_get_cache_meta( $novel_id );
	if ( $cached ) {
		$res             = idn_epub_format_cache_response( $cached, true );
		$res['ttlHours'] = $opts['ttl_hours'];
		wp_send_json_success( $res );
	}

	$lock_key = 'idn_epub_lock_' . $novel_id;
	if ( get_transient( $lock_key ) ) {
		wp_send_json_success(
			array(
				'status'     => 'generating',
				'ttlHours'   => $opts['ttl_hours'],
				'novelTitle' => html_entity_decode( get_the_title( $novel_id ), ENT_QUOTES, 'UTF-8' ),
			)
		);
	}

	global $wpdb;
	$ch_table = $wpdb->prefix . 'manga_chapters';
	$ch_total = 0;
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) === $ch_table ) {
		$ch_total = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$ch_table} WHERE post_id = %d", $novel_id )
		);
	}

	// Cek syarat minimal chapter dibaca untuk membuka kunci generate EPUB
	if ( is_user_logged_in() ) {
		$elig = idn_epub_check_generate_eligibility();
		if ( ! $elig['allowed'] ) {
			wp_send_json_success(
				array(
					'status'       => 'read_limit_locked',
					'ttlHours'     => $opts['ttl_hours'],
					'novelTitle'   => html_entity_decode( get_the_title( $novel_id ), ENT_QUOTES, 'UTF-8' ),
					'chapterCount' => $ch_total,
					'readCount'    => $elig['read_count'],
					'minChapters'  => $elig['min_chapters'],
					'remaining'    => $elig['remaining'],
				)
			);
		}
	}

	wp_send_json_success(
		array(
			'status'       => 'empty',
			'ttlHours'     => $opts['ttl_hours'],
			'novelTitle'   => html_entity_decode( get_the_title( $novel_id ), ENT_QUOTES, 'UTF-8' ),
			'chapterCount' => $ch_total,
		)
	);
}

add_action( 'wp_ajax_idn_epub_generate', 'idn_epub_ajax_generate' );
add_action( 'wp_ajax_nopriv_idn_epub_generate', 'idn_epub_ajax_generate' );
function idn_epub_ajax_generate() {
	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );

	$novel_id = isset( $_POST['novel_id'] ) ? absint( $_POST['novel_id'] ) : 0;
	if ( ! $novel_id || get_post_type( $novel_id ) !== 'wp-manga' || get_post_status( $novel_id ) !== 'publish' ) {
		wp_send_json_error( array( 'message' => 'Novel tidak valid.' ), 400 );
	}

	$opts = idn_epub_get_settings();
	if ( $opts['access_mode'] === 'logged_in' && ! is_user_logged_in() ) {
		wp_send_json_error( array( 'message' => 'Silakan masuk akun terlebih dahulu untuk mengunduh EPUB.' ), 401 );
	}

	// Jika cache sudah tersedia, langsung kembalikan
	$cached = idn_epub_get_cache_meta( $novel_id );
	if ( $cached ) {
		$res             = idn_epub_format_cache_response( $cached, true );
		$res['ttlHours'] = $opts['ttl_hours'];
		wp_send_json_success( $res );
	}

	// Validasi keras di sisi server: tolak generate jika chapter dibaca < batas minimal
	if ( is_user_logged_in() ) {
		$elig = idn_epub_check_generate_eligibility();
		if ( ! $elig['allowed'] ) {
			wp_send_json_error(
				array(
					'message' => 'Baca minimal ' . $elig['min_chapters'] . ' chapter untuk membuka kunci generate EPUB (progres Anda: ' . $elig['read_count'] . '/' . $elig['min_chapters'] . ' chapter).',
				),
				403
			);
		}
	}

	$lock_key = 'idn_epub_lock_' . $novel_id;
	if ( get_transient( $lock_key ) ) {
		wp_send_json_success(
			array(
				'status'   => 'generating',
				'ttlHours' => $opts['ttl_hours'],
				'message'  => 'Pembaca lain sedang menyusun EPUB novel ini. Menunggu hasil siap...',
			)
		);
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		$rate_key   = 'idn_epub_rate_' . substr( idn_epub_client_ip_hash(), 0, 20 );
		$rate_count = (int) get_transient( $rate_key );
		if ( $rate_count >= 6 ) {
			wp_send_json_error(
				array( 'message' => 'Terlalu banyak permintaan generate baru dalam waktu singkat. Coba lagi beberapa menit lagi.' ),
				429
			);
		}
		set_transient( $rate_key, $rate_count + 1, 10 * MINUTE_IN_SECONDS );
	}

	set_transient( $lock_key, 1, 120 );

	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 180 );
	}
	@ini_set( 'memory_limit', '256M' );

	$built = idn_epub_build_binary( $novel_id );
	if ( is_wp_error( $built ) ) {
		delete_transient( $lock_key );
		wp_send_json_error( array( 'message' => $built->get_error_message() ), 500 );
	}

	global $wpdb;
	$table     = idn_epub_table_name();
	$cache_key = 'novel_' . $novel_id . '_full';
	$now       = time();
	$expires   = $now + idn_epub_get_ttl_seconds();

	$pkt_row = $wpdb->get_row( "SHOW VARIABLES LIKE 'max_allowed_packet'" );
	if ( $pkt_row && isset( $pkt_row->Value ) && (int) $pkt_row->Value > 0 ) {
		$max_pkt = (int) $pkt_row->Value;
		if ( $built['file_size'] > ( $max_pkt - 524288 ) ) {
			delete_transient( $lock_key );
			wp_send_json_error(
				array(
					'message' => 'Ukuran EPUB (' . idn_epub_format_bytes( $built['file_size'] ) . ') melebihi batas paket database server (' . idn_epub_format_bytes( $max_pkt ) . ').',
				),
				500
			);
		}
	}

	$wpdb->delete( $table, array( 'cache_key' => $cache_key ), array( '%s' ) );

	$inserted = $wpdb->insert(
		$table,
		array(
			'novel_id'       => $novel_id,
			'cache_key'      => $cache_key,
			'novel_title'    => $built['novel_title'],
			'chapter_count'  => $built['chapter_count'],
			'file_name'      => $built['file_name'],
			'file_size'      => $built['file_size'],
			'epub_data'      => $built['binary'],
			'download_count' => 0,
			'created_at'     => $now,
			'expires_at'     => $expires,
		),
		array( '%d', '%s', '%s', '%d', '%s', '%d', '%s', '%d', '%d', '%d' )
	);

	delete_transient( $lock_key );

	if ( ! $inserted ) {
		wp_send_json_error( array( 'message' => 'Gagal menyimpan file EPUB ke database.' ), 500 );
	}

	$fresh = idn_epub_get_cache_meta( $novel_id );
	if ( ! $fresh ) {
		wp_send_json_error( array( 'message' => 'Gagal memverifikasi cache EPUB.' ), 500 );
	}

	$res             = idn_epub_format_cache_response( $fresh, false );
	$res['ttlHours'] = $opts['ttl_hours'];
	wp_send_json_success( $res );
}

add_action( 'wp_ajax_idn_epub_download', 'idn_epub_ajax_download' );
add_action( 'wp_ajax_nopriv_idn_epub_download', 'idn_epub_ajax_download' );
function idn_epub_ajax_download() {
	$novel_id = isset( $_GET['novel_id'] ) ? absint( $_GET['novel_id'] ) : 0;
	if ( ! $novel_id ) {
		wp_die( 'Parameter novel tidak valid.', 'Unduh EPUB', array( 'response' => 400 ) );
	}

	$opts = idn_epub_get_settings();
	if ( $opts['access_mode'] === 'logged_in' && ! is_user_logged_in() ) {
		wp_die( 'Silakan masuk akun terlebih dahulu untuk mengunduh EPUB.', 'Akses Dibatasi', array( 'response' => 403 ) );
	}

	global $wpdb;
	idn_epub_cleanup_expired();

	$table     = idn_epub_table_name();
	$cache_key = 'novel_' . $novel_id . '_full';

	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT id, file_name, file_size, epub_data
			 FROM {$table}
			 WHERE cache_key = %s AND expires_at > %d
			 LIMIT 1",
			$cache_key,
			time()
		)
	);

	if ( ! $row || empty( $row->epub_data ) ) {
		wp_die(
			'Cache EPUB novel ini sudah kedaluwarsa atau belum dibuat. Silakan kembali ke halaman novel dan klik Generate EPUB kembali.',
			'EPUB Kedaluwarsa',
			array(
				'response'  => 404,
				'back_link' => true,
			)
		);
	}

	$wpdb->query(
		$wpdb->prepare(
			"UPDATE {$table} SET download_count = download_count + 1 WHERE id = %d",
			absint( $row->id )
		)
	);

	while ( ob_get_level() > 0 ) {
		@ob_end_clean();
	}

	$safe_name = sanitize_file_name( $row->file_name ?: ( 'novel-' . $novel_id . '.epub' ) );

	nocache_headers();
	header( 'X-LiteSpeed-Cache-Control: no-cache' );
	header( 'Content-Type: application/epub+zip' );
	header( 'Content-Disposition: attachment; filename="' . $safe_name . '"' );
	header( 'Content-Length: ' . strlen( $row->epub_data ) );
	header( 'Content-Transfer-Encoding: binary' );

	echo $row->epub_data;
	exit;
}

/* ==========================================================================
   6. MUAT ASET CSS & JS SELEKTIF (KHUSUS HALAMAN INFO NOVEL)
   ========================================================================== */
add_action( 'wp_enqueue_scripts', 'idn_epub_enqueue_assets', 105 );
function idn_epub_enqueue_assets() {
	if ( ! is_singular( 'wp-manga' ) || get_query_var( 'chapter' ) ) {
		return;
	}

	$novel_id = get_queried_object_id();
	if ( ! $novel_id ) {
		return;
	}

	$css_path = get_stylesheet_directory() . '/assets/css/epub-downloader.css';
	$js_path  = get_stylesheet_directory() . '/assets/js/epub-downloader.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style(
			'idn-epub-downloader',
			get_stylesheet_directory_uri() . '/assets/css/epub-downloader.css',
			array(),
			filemtime( $css_path )
		);
	}

	if ( file_exists( $js_path ) ) {
		wp_enqueue_script(
			'idn-epub-downloader',
			get_stylesheet_directory_uri() . '/assets/js/epub-downloader.js',
			array(),
			filemtime( $js_path ),
			true
		);

		$opts = idn_epub_get_settings();
		wp_localize_script(
			'idn-epub-downloader',
			'IDN_EPUB_CFG',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'novelId'    => $novel_id,
				'novelTitle' => html_entity_decode( get_the_title( $novel_id ), ENT_QUOTES, 'UTF-8' ),
				'ttlHours'   => $opts['ttl_hours'],
			)
		);
	}
}

/* ==========================================================================
   7. DASHBOARD PENGELOLAAN ADMIN (WP ADMIN -> NOVEL -> CACHE EPUB)
   ========================================================================== */
add_action( 'admin_menu', 'idn_epub_register_admin_menu', 30 );
function idn_epub_register_admin_menu() {
	add_submenu_page(
		'edit.php?post_type=wp-manga',
		'Cache EPUB Novel',
		'Cache EPUB',
		'manage_options',
		'idn-epub-cache',
		'idn_epub_render_admin_page'
	);
}

function idn_epub_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	global $wpdb;
	$table  = idn_epub_table_name();
	$notice = '';

	if ( isset( $_POST['idn_epub_admin_action'] ) && check_admin_referer( 'idn_epub_admin_nonce' ) ) {
		$act = sanitize_key( wp_unslash( $_POST['idn_epub_admin_action'] ) );

		if ( $act === 'save_settings' ) {
			$new_opts = array(
				'ttl_hours'         => isset( $_POST['ttl_hours'] ) ? max( 1, min( 168, absint( $_POST['ttl_hours'] ) ) ) : 12,
				'access_mode'       => ( isset( $_POST['access_mode'] ) && $_POST['access_mode'] === 'all' ) ? 'all' : 'logged_in',
				'min_read_chapters' => isset( $_POST['min_read_chapters'] ) ? max( 0, min( 5000, absint( $_POST['min_read_chapters'] ) ) ) : 30,
				'include_cover'     => ! empty( $_POST['include_cover'] ) ? 1 : 0,
			);
			update_option( 'idn_epub_settings', $new_opts );
			$notice = 'Pengaturan EPUB berhasil disimpan.';
		} elseif ( $act === 'delete_one' && ! empty( $_POST['cache_id'] ) ) {
			$wpdb->delete( $table, array( 'id' => absint( $_POST['cache_id'] ) ), array( '%d' ) );
			$notice = 'Cache EPUB dipilih telah dihapus dari database.';
		} elseif ( $act === 'purge_expired' ) {
			idn_epub_cleanup_expired();
			$notice = 'Seluruh cache EPUB yang kedaluwarsa telah dibersihkan.';
		} elseif ( $act === 'purge_all' ) {
			$wpdb->query( "TRUNCATE TABLE {$table}" );
			$notice = 'Seluruh cache EPUB di database berhasil dikosongkan.';
		}
	}

	idn_epub_cleanup_expired();
	$opts = idn_epub_get_settings();
	$rows = $wpdb->get_results(
		"SELECT id, novel_id, novel_title, chapter_count, file_name, file_size, download_count, created_at, expires_at
		 FROM {$table}
		 ORDER BY created_at DESC"
	);

	$total_items = is_array( $rows ) ? count( $rows ) : 0;
	$total_bytes = 0;
	$total_dl    = 0;
	if ( is_array( $rows ) ) {
		foreach ( $rows as $r ) {
			$total_bytes += (int) $r->file_size;
			$total_dl    += (int) $r->download_count;
		}
	}
	$now = time();
	?>
	<div class="wrap">
		<h1>Cache EPUB Novel (Database)</h1>
		<p>File EPUB yang di-generate pengguna disimpan sementara di tabel <code><?php echo esc_html( $table ); ?></code> selama <strong><?php echo esc_html( $opts['ttl_hours'] ); ?> jam</strong> agar dapat digunakan langsung oleh pembaca lain, lalu terhapus otomatis setelah kedaluwarsa.</p>

		<?php if ( $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
		<?php endif; ?>

		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin:16px 0 22px;">
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;">
				<div style="color:#646970;font-size:12px;font-weight:600;text-transform:uppercase;">EPUB Aktif di DB</div>
				<div style="font-size:26px;font-weight:700;margin-top:4px;color:#0f172a;"><?php echo esc_html( $total_items ); ?></div>
			</div>
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;">
				<div style="color:#646970;font-size:12px;font-weight:600;text-transform:uppercase;">Total Ukuran DB</div>
				<div style="font-size:26px;font-weight:700;margin-top:4px;color:#0f172a;"><?php echo esc_html( idn_epub_format_bytes( $total_bytes ) ); ?></div>
			</div>
			<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;">
				<div style="color:#646970;font-size:12px;font-weight:600;text-transform:uppercase;">Unduhan Dari Cache Aktif</div>
				<div style="font-size:26px;font-weight:700;margin-top:4px;color:#0f172a;"><?php echo esc_html( $total_dl ); ?>x</div>
			</div>
		</div>

		<div style="background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:18px;margin-bottom:22px;">
			<h2 style="margin-top:0;">Pengaturan Generator EPUB</h2>
			<form method="post">
				<?php wp_nonce_field( 'idn_epub_admin_nonce' ); ?>
				<input type="hidden" name="idn_epub_admin_action" value="save_settings">
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="idn-epub-ttl">Masa Simpan Cache (Jam)</label></th>
						<td>
							<input type="number" id="idn-epub-ttl" name="ttl_hours" min="1" max="168" value="<?php echo esc_attr( $opts['ttl_hours'] ); ?>" class="small-text"> jam
							<p class="description">Bawaan: 12 jam. Setelah lewat batas ini, EPUB otomatis terhapus dari database.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="idn-epub-access">Akses Unduhan</label></th>
						<td>
							<select id="idn-epub-access" name="access_mode">
								<option value="logged_in" <?php selected( $opts['access_mode'], 'logged_in' ); ?>>Khusus Pengguna Login</option>
								<option value="all" <?php selected( $opts['access_mode'], 'all' ); ?>>Semua Pengunjung (Tamu &amp; Login)</option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="idn-epub-min-read">Minimal Chapter Dibaca (Generate)</label></th>
						<td>
							<input type="number" id="idn-epub-min-read" name="min_read_chapters" min="0" max="5000" value="<?php echo esc_attr( $opts['min_read_chapters'] ); ?>" class="small-text"> chapter
							<p class="description">Bawaan: 30 chapter unik. Pengguna harus membaca minimal jumlah ini (saat login) untuk membuka kunci <em>generate</em> EPUB baru. Isi 0 untuk menonaktifkan.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Sampul Novel di EPUB</th>
						<td>
							<label>
								<input type="checkbox" name="include_cover" value="1" <?php checked( $opts['include_cover'], 1 ); ?>>
								Sertakan gambar sampul terkompresi (maks lebar 600px JPEG) di dalam file EPUB
							</label>
						</td>
					</tr>
				</table>
				<p class="submit" style="margin-bottom:0;padding-bottom:0;">
					<button type="submit" class="button button-primary">Simpan Pengaturan</button>
				</p>
			</form>
		</div>

		<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
			<h2 style="margin:0;">Daftar Cache EPUB Aktif</h2>
			<div style="display:flex;gap:8px;">
				<form method="post" style="margin:0;">
					<?php wp_nonce_field( 'idn_epub_admin_nonce' ); ?>
					<input type="hidden" name="idn_epub_admin_action" value="purge_expired">
					<button type="submit" class="button">Bersihkan Kedaluwarsa</button>
				</form>
				<form method="post" style="margin:0;" onsubmit="return confirm('Kosongkan seluruh cache EPUB di database?');">
					<?php wp_nonce_field( 'idn_epub_admin_nonce' ); ?>
					<input type="hidden" name="idn_epub_admin_action" value="purge_all">
					<button type="submit" class="button button-link-delete">Kosongkan Semua Cache</button>
				</form>
			</div>
		</div>

		<table class="widefat striped">
			<thead>
				<tr>
					<th>Judul Novel</th>
					<th>Chapter</th>
					<th>Ukuran</th>
					<th>Diunduh</th>
					<th>Dibuat</th>
					<th>Sisa Waktu</th>
					<th>Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="7">Belum ada file EPUB aktif di database.</td></tr>
				<?php else : ?>
					<?php foreach ( $rows as $r ) :
						$rem_sec = max( 0, (int) $r->expires_at - $now );
						$rem_h   = floor( $rem_sec / 3600 );
						$rem_m   = floor( ( $rem_sec % 3600 ) / 60 );
						$dl_url  = add_query_arg(
							array(
								'action'   => 'idn_epub_download',
								'novel_id' => absint( $r->novel_id ),
							),
							admin_url( 'admin-ajax.php' )
						);
						?>
						<tr>
							<td>
								<strong><a href="<?php echo esc_url( get_permalink( $r->novel_id ) ); ?>" target="_blank"><?php echo esc_html( $r->novel_title ); ?></a></strong>
								<div style="font-size:12px;color:#646970;"><?php echo esc_html( $r->file_name ); ?></div>
							</td>
							<td><?php echo esc_html( $r->chapter_count ); ?> Ch.</td>
							<td><?php echo esc_html( idn_epub_format_bytes( $r->file_size ) ); ?></td>
							<td><?php echo esc_html( $r->download_count ); ?>x</td>
							<td><?php echo esc_html( wp_date( 'd M Y, H:i', (int) $r->created_at ) ); ?></td>
							<td><strong><?php echo esc_html( $rem_h . ' jam ' . $rem_m . ' mnt' ); ?></strong></td>
							<td>
								<a href="<?php echo esc_url( $dl_url ); ?>" class="button button-small">Unduh</a>
								<form method="post" style="display:inline-block;margin-left:4px;">
									<?php wp_nonce_field( 'idn_epub_admin_nonce' ); ?>
									<input type="hidden" name="idn_epub_admin_action" value="delete_one">
									<input type="hidden" name="cache_id" value="<?php echo esc_attr( $r->id ); ?>">
									<button type="submit" class="button button-small button-link-delete">Hapus</button>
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
