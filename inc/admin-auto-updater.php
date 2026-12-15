<?php
/**
 * Modul Auto Update Novel (Dual-Mode: Auto-Cron Berjadwal & Impor URL 1-Klik)
 * Mesin Terjemahan: Google Translate (Versi Gratis Tanpa API Key & Versi Cloud API v2)
 * Arsitektur Modular Idnoveland (madara-child)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IDN_AU_OPT_SETTINGS', 'idn_au_settings_v1' );
define( 'IDN_AU_OPT_FEEDS', 'idn_au_feeds_v1' );
define( 'IDN_AU_OPT_LOGS', 'idn_au_logs_v1' );
define( 'IDN_AU_CRON_HOOK', 'idn_au_cron_process_event' );

/* ========================================================
   1. TABEL ANTREAN DRAFT & JADWAL CRON KUSTOM
   ======================================================== */
function idn_au_get_queue_table() {
	global $wpdb;
	return $wpdb->prefix . 'idn_auto_queue';
}

function idn_au_maybe_install_table() {
	if ( get_option( 'idn_au_db_version' ) === '1.0' ) {
		return;
	}
	global $wpdb;
	$table   = idn_au_get_queue_table();
	$charset = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE IF NOT EXISTS {$table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		feed_id VARCHAR(64) NOT NULL DEFAULT '',
		manga_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
		source_url TEXT NOT NULL,
		source_hash CHAR(32) NOT NULL,
		chapter_name VARCHAR(255) NOT NULL DEFAULT '',
		chapter_subtitle VARCHAR(255) NOT NULL DEFAULT '',
		translated_html LONGTEXT NOT NULL,
		status VARCHAR(20) NOT NULL DEFAULT 'draft',
		created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		KEY idx_manga_hash (manga_id, source_hash),
		KEY idx_status (status)
	) {$charset};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	update_option( 'idn_au_db_version', '1.0', false );
}
add_action( 'admin_init', 'idn_au_maybe_install_table' );

add_filter( 'cron_schedules', function( $schedules ) {
	$schedules['idn_30min'] = array(
		'interval' => 1800,
		'display'  => 'Setiap 30 Menit (Idnoveland)',
	);
	$schedules['idn_2hours'] = array(
		'interval' => 7200,
		'display'  => 'Setiap 2 Jam (Idnoveland)',
	);
	$schedules['idn_6hours'] = array(
		'interval' => 21600,
		'display'  => 'Setiap 6 Jam (Idnoveland)',
	);
	return $schedules;
} );

function idn_au_get_settings() {
	$defaults = array(
		'gt_mode'       => 'free', // 'free' (Tanpa API Key) atau 'cloud_api' (Google Cloud Translate v2)
		'gt_api_key'    => '',
		'target_lang'   => 'id',
		'batch_delay'   => 1,
		'cron_enabled'  => 1,
		'cron_interval' => 'hourly',
	);
	$saved = get_option( IDN_AU_OPT_SETTINGS, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

function idn_au_reschedule_cron() {
	$settings = idn_au_get_settings();
	$ts       = wp_next_scheduled( IDN_AU_CRON_HOOK );

	if ( empty( $settings['cron_enabled'] ) ) {
		if ( $ts ) {
			wp_unschedule_event( $ts, IDN_AU_CRON_HOOK );
		}
		return;
	}

	$interval = in_array( $settings['cron_interval'], array( 'idn_30min', 'hourly', 'idn_2hours', 'idn_6hours' ), true )
		? $settings['cron_interval']
		: 'hourly';

	if ( ! $ts ) {
		wp_schedule_event( time() + 120, $interval, IDN_AU_CRON_HOOK );
	}
}
add_action( 'init', 'idn_au_reschedule_cron' );

function idn_au_add_log( $level, $message ) {
	$logs = get_option( IDN_AU_OPT_LOGS, array() );
	if ( ! is_array( $logs ) ) {
		$logs = array();
	}
	array_unshift( $logs, array(
		'time'    => current_time( 'Y-m-d H:i:s' ),
		'level'   => sanitize_key( $level ),
		'message' => sanitize_text_field( $message ),
	) );
	$logs = array_slice( $logs, 0, 60 );
	update_option( IDN_AU_OPT_LOGS, $logs, false );
}

/* ========================================================
   2. MESIN SCRAPER HTML / RSS + KONVERTER CSS KE XPATH
   ======================================================== */
function idn_au_fetch_html( $url ) {
	$url = esc_url_raw( trim( $url ) );
	if ( empty( $url ) ) {
		return new WP_Error( 'empty_url', 'URL sumber kosong.' );
	}

	$response = wp_remote_get( $url, array(
		'timeout'     => 30,
		'redirection' => 5,
		'headers'     => array(
			'User-Agent'      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
			'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
			'Accept-Language' => 'en-US,en;q=0.9,id;q=0.8',
		),
	) );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = (string) wp_remote_retrieve_body( $response );

	if ( $code === 403 || $code === 503 || stripos( $body, 'cf-browser-verification' ) !== false || stripos( $body, 'Just a moment...' ) !== false ) {
		return new WP_Error( 'cloudflare_blocked', 'Situs sumber memblokir server (HTTP ' . $code . ' / proteksi Cloudflare). Gunakan RSS Feed atau situs sumber alternatif tanpa Cloudflare.' );
	}
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'http_error', 'Gagal mengakses URL sumber (HTTP ' . $code . ').' );
	}

	return $body;
}

function idn_au_resolve_url( $base_url, $rel_url ) {
	$rel_url = trim( (string) $rel_url );
	if ( empty( $rel_url ) ) {
		return '';
	}
	if ( preg_match( '#^https?://#i', $rel_url ) ) {
		return $rel_url;
	}
	$parts = wp_parse_url( $base_url );
	if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return $rel_url;
	}
	$origin = $parts['scheme'] . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . $parts['port'] : '' );
	if ( strpos( $rel_url, '//' ) === 0 ) {
		return $parts['scheme'] . ':' . $rel_url;
	}
	if ( strpos( $rel_url, '/' ) === 0 ) {
		return $origin . $rel_url;
	}
	$path = isset( $parts['path'] ) ? preg_replace( '#/[^/]*$#', '/', $parts['path'] ) : '/';
	return $origin . $path . $rel_url;
}

function idn_au_css_to_xpath( $selector ) {
	$selector = trim( (string) $selector );
	if ( empty( $selector ) ) {
		return '';
	}
	if ( strpos( $selector, '//' ) === 0 || strpos( $selector, './/' ) === 0 ) {
		return $selector;
	}

	$groups = array_map( 'trim', explode( ',', $selector ) );
	$xpaths = array();

	foreach ( $groups as $group ) {
		if ( empty( $group ) ) {
			continue;
		}
		$group  = preg_replace( '/\s*>\s*/', ' > ', $group );
		$tokens = preg_split( '/\s+/', $group );
		$xp     = '';
		$axis   = '//';

		foreach ( $tokens as $token ) {
			if ( $token === '>' ) {
				$axis = '/';
				continue;
			}
			$tag        = '*';
			$conditions = array();

			if ( preg_match( '/^([a-zA-Z0-9_-]+)/', $token, $m ) ) {
				$tag   = $m[1];
				$token = substr( $token, strlen( $m[1] ) );
			}
			if ( preg_match_all( '/#([a-zA-Z0-9_-]+)/', $token, $ids ) ) {
				foreach ( $ids[1] as $id_val ) {
					$conditions[] = '@id="' . $id_val . '"';
				}
			}
			if ( preg_match_all( '/\.([a-zA-Z0-9_-]+)/', $token, $classes ) ) {
				foreach ( $classes[1] as $cls_val ) {
					$conditions[] = 'contains(concat(" ", normalize-space(@class), " "), " ' . $cls_val . ' ")';
				}
			}
			$xp  .= $axis . $tag . ( ! empty( $conditions ) ? '[' . implode( ' and ', $conditions ) . ']' : '' );
			$axis = '//';
		}
		if ( $xp !== '' ) {
			$xpaths[] = $xp;
		}
	}

	return implode( ' | ', $xpaths );
}

function idn_au_extract_chapter_links( $toc_url, $link_selector = '', $order_mode = 'reverse', $next_selector = '', $manga_id = 0, $needed_new = 0 ) {
	$all_links    = array();
	$seen_urls    = array();
	$visited_tocs = array();
	$current_url  = $toc_url;
	$max_pages    = ( $needed_new > 0 ) ? 45 : 3; // Saat Cron: tembus hingga 45 halaman; saat Uji Selector: cek 3 halaman awal
	$new_found    = 0;

	for ( $page = 1; $page <= $max_pages; $page++ ) {
		if ( empty( $current_url ) || isset( $visited_tocs[ $current_url ] ) ) {
			break;
		}
		$visited_tocs[ $current_url ] = true;

		if ( $page > 1 ) {
			usleep( 350000 ); // Jeda 0.35 detik antar-halaman pagination agar aman
		}

		$raw = idn_au_fetch_html( $current_url );
		if ( is_wp_error( $raw ) ) {
			if ( $page === 1 ) {
				return $raw;
			}
			break;
		}

		$page_links = array();
		$trimmed    = ltrim( $raw );

		// 1. Jika sumber berupa RSS / Atom XML
		if ( $page === 1 && ( strpos( $trimmed, '<?xml' ) === 0 || stripos( $trimmed, '<rss' ) === 0 || stripos( $trimmed, '<feed' ) === 0 ) ) {
			libxml_use_internal_errors( true );
			$xml = simplexml_load_string( $raw );
			libxml_clear_errors();
			if ( $xml ) {
				if ( isset( $xml->channel->item ) ) {
					foreach ( $xml->channel->item as $item ) {
						$href  = trim( (string) $item->link );
						$title = trim( (string) $item->title );
						if ( $href && ! isset( $seen_urls[ $href ] ) ) {
							$seen_urls[ $href ] = true;
							$page_links[]       = array( 'url' => $href, 'title' => $title );
						}
					}
				} elseif ( isset( $xml->entry ) ) {
					foreach ( $xml->entry as $entry ) {
						$href  = isset( $entry->link['href'] ) ? trim( (string) $entry->link['href'] ) : trim( (string) $entry->link );
						$title = trim( (string) $entry->title );
						if ( $href && ! isset( $seen_urls[ $href ] ) ) {
							$seen_urls[ $href ] = true;
							$page_links[]       = array( 'url' => $href, 'title' => $title );
						}
					}
				}
			}
			$all_links = array_merge( $all_links, $page_links );
			break;
		}

		// 2. Parsing HTML daftar chapter & deteksi tombol Next pagination
		if ( ! class_exists( 'DOMDocument' ) ) {
			return new WP_Error( 'no_dom', 'Ekstensi PHP DOM tidak aktif di hosting.' );
		}

		libxml_use_internal_errors( true );
		$dom = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $raw, LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();

		$xpath    = new DOMXPath( $dom );
		$selector = ! empty( $link_selector ) ? $link_selector : '.wp-manga-chapter a, .list-chapter a, .chapter-list a, ul.main a';
		$xp_query = idn_au_css_to_xpath( $selector );
		$nodes    = $xp_query ? @$xpath->query( $xp_query ) : false;

		if ( $nodes && $nodes->length > 0 ) {
			foreach ( $nodes as $node ) {
				$href = $node->getAttribute( 'href' );
				if ( empty( $href ) || strpos( $href, '#' ) === 0 || stripos( $href, 'javascript:' ) === 0 ) {
					continue;
				}
				$abs_url = idn_au_resolve_url( $current_url, $href );
				if ( isset( $seen_urls[ $abs_url ] ) ) {
					continue;
				}
				$seen_urls[ $abs_url ] = true;
				$title                 = trim( preg_replace( '/\s+/', ' ', $node->textContent ) );
				$page_links[]          = array(
					'url'   => $abs_url,
					'title' => $title,
				);
			}
		}

		if ( empty( $page_links ) ) {
			if ( $page === 1 ) {
				return new WP_Error( 'no_links', 'Tidak ditemukan tautan chapter. Periksa kembali CSS/XPath Selector Daftar Chapter.' );
			}
			break;
		}

		if ( $order_mode === 'reverse' ) {
			$page_links = array_reverse( $page_links );
		}

		foreach ( $page_links as $pl ) {
			$all_links[] = $pl;
			if ( $manga_id > 0 && $needed_new > 0 ) {
				$guess = idn_au_parse_title_subtitle( $pl['title'] );
				if ( ! idn_au_is_duplicate_chapter( $manga_id, $pl['url'], $guess['name'] ) ) {
					$new_found++;
				}
			}
		}

		// Berhenti menelusuri halaman Next jika jatah bab baru per siklus sudah terpenuhi
		if ( $needed_new > 0 && $new_found >= $needed_new ) {
			break;
		}

		// Cari tautan halaman berikutnya (Next)
		$next_url = '';
		if ( trim( (string) $next_selector ) !== '' ) {
			$next_xp    = idn_au_css_to_xpath( $next_selector );
			$next_nodes = $next_xp ? @$xpath->query( $next_xp ) : false;
			if ( $next_nodes && $next_nodes->length > 0 ) {
				foreach ( $next_nodes as $nn ) {
					$nhref = trim( (string) $nn->getAttribute( 'href' ) );
					if ( $nhref !== '' && strpos( $nhref, '#' ) !== 0 && stripos( $nhref, 'javascript:' ) !== 0 ) {
						$candidate = idn_au_resolve_url( $current_url, $nhref );
						if ( ! isset( $visited_tocs[ $candidate ] ) ) {
							$next_url = $candidate;
							break;
						}
					}
				}
			}
		}

		if ( $next_url === '' ) {
			break;
		}
		$current_url = $next_url;
	}

	return $all_links;
}

function idn_au_extract_chapter_content( $chapter_url, $content_selector = '', $title_selector = '', $remove_patterns = '' ) {
	$raw = idn_au_fetch_html( $chapter_url );
	if ( is_wp_error( $raw ) ) {
		return $raw;
	}
	if ( ! class_exists( 'DOMDocument' ) ) {
		return new WP_Error( 'no_dom', 'Ekstensi PHP DOM tidak aktif di hosting.' );
	}

	libxml_use_internal_errors( true );
	$dom = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $raw, LIBXML_NOERROR | LIBXML_NOWARNING );
	libxml_clear_errors();
	$xpath = new DOMXPath( $dom );

	$raw_title   = '';
	$t_selector  = ! empty( $title_selector ) ? $title_selector : '#chapter-heading, .chr-title, .chapter-title, h1, h2';
	$t_xp        = idn_au_css_to_xpath( $t_selector );
	$title_nodes = $t_xp ? @$xpath->query( $t_xp ) : false;
	if ( $title_nodes && $title_nodes->length > 0 ) {
		$raw_title = trim( preg_replace( '/\s+/', ' ', $title_nodes->item( 0 )->textContent ) );
	}

	$c_selector = ! empty( $content_selector ) ? $content_selector : '.reading-content, .chr-c, #chapter-content, .chapter-content, .entry-content';
	$c_xp       = idn_au_css_to_xpath( $c_selector );
	$c_nodes    = $c_xp ? @$xpath->query( $c_xp ) : false;

	if ( ! $c_nodes || $c_nodes->length === 0 ) {
		return new WP_Error( 'no_content', 'Wadah konten tidak ditemukan. Periksa CSS Selector Konten Chapter.' );
	}

	$container = $c_nodes->item( 0 );

	$junk_tags = $xpath->query( './/script|.//style|.//noscript|.//iframe|.//ins|.//button|.//form|.//nav|.//aside', $container );
	if ( $junk_tags ) {
		$to_remove = array();
		foreach ( $junk_tags as $jn ) {
			$to_remove[] = $jn;
		}
		foreach ( $to_remove as $jn ) {
			if ( $jn->parentNode ) {
				$jn->parentNode->removeChild( $jn );
			}
		}
	}

	$paragraphs = array();
	$p_nodes    = $xpath->query( './/p', $container );
	if ( $p_nodes && $p_nodes->length >= 3 ) {
		foreach ( $p_nodes as $p ) {
			$txt = trim( preg_replace( '/\s+/u', ' ', $p->textContent ) );
			if ( $txt !== '' ) {
				$paragraphs[] = $txt;
			}
		}
	} else {
		$inner_html = '';
		foreach ( $container->childNodes as $child ) {
			$inner_html .= $dom->saveHTML( $child );
		}
		$inner_html = preg_replace( '#<br\s*/?>#i', "\n", $inner_html );
		$inner_html = preg_replace( '#</(div|p|h[1-6]|li)>#i', "\n", $inner_html );
		$plain      = html_entity_decode( wp_strip_all_tags( $inner_html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$lines      = preg_split( '/\r?\n+/', $plain );
		foreach ( $lines as $line ) {
			$line = trim( preg_replace( '/\s+/u', ' ', $line ) );
			if ( $line !== '' ) {
				$paragraphs[] = $line;
			}
		}
	}

	$filters = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) $remove_patterns ) ) );
	$cleaned = array();
	foreach ( $paragraphs as $p_text ) {
		$skip = false;
		foreach ( $filters as $bad_phrase ) {
			if ( stripos( $p_text, $bad_phrase ) !== false ) {
				$skip = true;
				break;
			}
		}
		if ( ! $skip ) {
			$cleaned[] = $p_text;
		}
	}

	if ( empty( $cleaned ) ) {
		return new WP_Error( 'empty_paragraphs', 'Isi paragraf cerita kosong setelah dibersihkan.' );
	}

	return array(
		'raw_title'  => $raw_title,
		'paragraphs' => $cleaned,
	);
}

/* ========================================================
   3. PEMECAH NOMOR CHAPTER & SUB-JUDUL OTOMATIS
   ======================================================== */
function idn_au_parse_title_subtitle( $raw_title ) {
	$raw_title = trim( preg_replace( '/^[#*\s]+/', '', (string) $raw_title ) );
	$raw_title = trim( preg_replace( '/[*]+/', '', $raw_title ) );

	if ( preg_match( '/^((?:Chapter|Ch\.?|Bab|Episode|Ep\.?|Prolog|Epilog|Side\s*Story)\s*[0-9]+(?:\.[0-9]+)?)\s*(?:[:\-–—|]\s*|\((.+)\)|\[(.+)\]|\s+)(.*)$/iu', $raw_title, $m ) ) {
		$ch_name = preg_replace( '/^(?:Ch\.?)\s*/i', 'Chapter ', trim( $m[1] ) );
		$sub     = ! empty( $m[2] ) ? $m[2] : ( ! empty( $m[3] ) ? $m[3] : $m[4] );
		return array(
			'name'     => trim( $ch_name ),
			'subtitle' => trim( $sub ),
		);
	}

	if ( preg_match( '/^([0-9]+(?:\.[0-9]+)?)\s*[\.:\-–—]\s*(.+)$/u', $raw_title, $m ) ) {
		return array(
			'name'     => 'Chapter ' . ltrim( $m[1], '0' ),
			'subtitle' => trim( $m[2] ),
		);
	}

	return array(
		'name'     => $raw_title !== '' ? $raw_title : 'Chapter Baru',
		'subtitle' => '',
	);
}

/* ========================================================
   4. MESIN AUTO-TRANSLATE GOOGLE TRANSLATE (GRATIS & CLOUD API)
      + GLOSARIUM PINTAR (TOKEN LOCK + WHOLE WORD)
   ======================================================== */
function idn_au_map_lang_code( $lang ) {
	$map = array(
		'auto'    => 'auto',
		'Inggris' => 'en',
		'Jepang'  => 'ja',
		'Korea'   => 'ko',
		'China'   => 'zh-CN',
		'Lainnya' => 'auto',
		'en'      => 'en',
		'ja'      => 'ja',
		'ko'      => 'ko',
		'zh-CN'   => 'zh-CN',
		'zh-TW'   => 'zh-TW',
	);
	return isset( $map[ $lang ] ) ? $map[ $lang ] : 'auto';
}

function idn_au_parse_glossary_pairs( $glossary_raw ) {
	$pairs = array();
	$lines = preg_split( '/\r?\n/', (string) $glossary_raw );
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( $line === '' || strpos( $line, '=' ) === false ) {
			continue;
		}
		list( $from, $to ) = array_map( 'trim', explode( '=', $line, 2 ) );
		if ( $from !== '' && $to !== '' ) {
			$pairs[] = array( 'from' => $from, 'to' => $to );
		}
	}
	// Urutkan dari frasa terpanjang agar istilah majemuk diproses lebih dulu
	usort( $pairs, function( $a, $b ) {
		return mb_strlen( $b['from'] ) - mb_strlen( $a['from'] );
	} );
	return $pairs;
}

function idn_au_google_translate_mobile( $text, $sl, $tl ) {
	$url = add_query_arg( array(
		'sl' => $sl,
		'tl' => $tl,
		'hl' => $tl,
	), 'https://translate.google.com/m' );

	$response = wp_remote_post( $url, array(
		'timeout' => 45,
		'headers' => array(
			'User-Agent'   => 'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
			'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
		),
		'body'    => array( 'q' => $text ),
	) );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$html = (string) wp_remote_retrieve_body( $response );

	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'gt_mobile_http', 'Google Mobile HTTP ' . $code );
	}

	if ( preg_match( '/<div[^>]*class=["\']result-container["\'][^>]*>(.*?)<\/div>/is', $html, $m ) ) {
		$decoded = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( trim( $decoded ) !== '' ) {
			return $decoded;
		}
	}

	return new WP_Error( 'gt_mobile_parse', 'Gagal membaca hasil Google Mobile.' );
}

function idn_au_edge_translate_text( $text, $sl, $tl ) {
	$token = get_transient( 'idn_au_edge_jwt' );
	if ( ! is_string( $token ) || $token === '' ) {
		$auth_res = wp_remote_get( 'https://edge.microsoft.com/translate/auth', array(
			'timeout' => 20,
			'headers' => array(
				'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
			),
		) );
		if ( is_wp_error( $auth_res ) ) {
			return $auth_res;
		}
		$token = trim( (string) wp_remote_retrieve_body( $auth_res ) );
		if ( $token === '' || substr_count( $token, '.' ) < 2 ) {
			return new WP_Error( 'edge_auth_fail', 'Gagal mendapatkan token cadangan Microsoft Translator.' );
		}
		set_transient( 'idn_au_edge_jwt', $token, 8 * MINUTE_IN_SECONDS );
	}

	$query = array(
		'api-version' => '3.0',
		'to'          => $tl,
	);
	if ( $sl !== 'auto' ) {
		$query['from'] = ( $sl === 'zh-CN' ) ? 'zh-Hans' : ( ( $sl === 'zh-TW' ) ? 'zh-Hant' : $sl );
	}

	$endpoint = add_query_arg( $query, 'https://api-edge.cognitive.microsofttranslator.com/translate' );
	$response = wp_remote_post( $endpoint, array(
		'timeout' => 45,
		'headers' => array(
			'Authorization' => 'Bearer ' . $token,
			'Content-Type'  => 'application/json; charset=utf-8',
		),
		'body'    => wp_json_encode( array( array( 'Text' => $text ) ), JSON_UNESCAPED_UNICODE ),
	) );

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 || empty( $data[0]['translations'][0]['text'] ) ) {
		return new WP_Error( 'edge_tr_fail', 'Cadangan Microsoft Translator gagal (HTTP ' . $code . ').' );
	}

	return (string) $data[0]['translations'][0]['text'];
}

function idn_au_google_translate_text( $text, $source_lang = 'auto' ) {
	$settings = idn_au_get_settings();
	$sl       = idn_au_map_lang_code( $source_lang );
	$tl       = ! empty( $settings['target_lang'] ) ? sanitize_text_field( $settings['target_lang'] ) : 'id';

	// Jalur Resmi: Google Cloud Translation API v2 (jika diaktifkan)
	if ( $settings['gt_mode'] === 'cloud_api' && ! empty( $settings['gt_api_key'] ) ) {
		$endpoint = 'https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode( trim( $settings['gt_api_key'] ) );
		$body_req = array(
			'q'      => $text,
			'target' => $tl,
			'format' => 'text',
		);
		if ( $sl !== 'auto' ) {
			$body_req['source'] = $sl;
		}

		$response = wp_remote_post( $endpoint, array(
			'timeout' => 45,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( $body_req ),
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || empty( $data['data']['translations'][0]['translatedText'] ) ) {
			$err = isset( $data['error']['message'] ) ? $data['error']['message'] : 'Google Cloud Translate API error (HTTP ' . $code . ').';
			return new WP_Error( 'gt_cloud_error', $err );
		}

		return html_entity_decode( (string) $data['data']['translations'][0]['translatedText'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	// LAPIS 1: Google Translate Utama (GTX) — lewati jika sedang cooldown 429
	if ( ! get_transient( 'idn_au_gt_gtx_cooldown' ) ) {
		$endpoint = add_query_arg( array(
			'client' => 'gtx',
			'sl'     => $sl,
			'tl'     => $tl,
			'dt'     => 't',
		), 'https://translate.googleapis.com/translate_a/single' );

		$response = wp_remote_post( $endpoint, array(
			'timeout' => 40,
			'headers' => array(
				'User-Agent'   => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
				'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
			),
			'body'    => array( 'q' => $text ),
		) );

		if ( ! is_wp_error( $response ) ) {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 200 && $code < 300 ) {
				$data = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( is_array( $data ) && ! empty( $data[0] ) && is_array( $data[0] ) ) {
					$out = '';
					foreach ( $data[0] as $segment ) {
						if ( isset( $segment[0] ) && is_string( $segment[0] ) ) {
							$out .= $segment[0];
						}
					}
					if ( $out !== '' ) {
						return $out;
					}
				}
			} elseif ( $code === 429 ) {
				// Tandai cooldown 10 menit agar tidak membuang waktu pada IP yang sedang dilimit
				set_transient( 'idn_au_gt_gtx_cooldown', 1, 10 * MINUTE_IN_SECONDS );
			}
		}
	}

	// LAPIS 2: Google Translate Mobile Mirror
	$mob = idn_au_google_translate_mobile( $text, $sl, $tl );
	if ( ! is_wp_error( $mob ) && trim( $mob ) !== '' ) {
		return $mob;
	}

	// LAPIS 3: Cadangan Microsoft Translator (bebas limit IP Google)
	$edge = idn_au_edge_translate_text( $text, $sl, $tl );
	if ( ! is_wp_error( $edge ) && trim( $edge ) !== '' ) {
		return $edge;
	}

	return new WP_Error( 'all_translators_busy', 'Semua jalur terjemahan gratis sedang sibuk sementara. Coba lagi dalam beberapa menit.' );
}

function idn_au_smart_split_text( $text, $max_chars = 2800 ) {
	$text = trim( (string) $text );
	if ( mb_strlen( $text, 'UTF-8' ) <= $max_chars ) {
		return array( $text );
	}

	// Lapis 2: Pecah di akhir kalimat (Latin & CJK, termasuk tanda kutip penutup)
	$sentences = preg_split( '/(?<=[.!?。！？]["”’\'」』\)\]]?)\s+|(?<=[。！？]["”’\'」』\)\]]?)/u', $text, -1, PREG_SPLIT_NO_EMPTY );
	if ( ! is_array( $sentences ) || empty( $sentences ) ) {
		$sentences = array( $text );
	}

	$chunks = array();
	$buffer = '';

	foreach ( $sentences as $sent ) {
		$sent = trim( $sent );
		if ( $sent === '' ) {
			continue;
		}

		// Jika 1 kalimat utuh masih melebihi batas, pecah di klausa atau spasi kata
		if ( mb_strlen( $sent, 'UTF-8' ) > $max_chars ) {
			if ( $buffer !== '' ) {
				$chunks[] = $buffer;
				$buffer   = '';
			}
			$remain = $sent;
			while ( mb_strlen( $remain, 'UTF-8' ) > $max_chars ) {
				$slice = mb_substr( $remain, 0, $max_chars, 'UTF-8' );
				$cut   = false;

				// Lapis 3: Tanda klausa (, ; — 、 ，) di paruh belakang potongan
				if ( preg_match( '/^(.+[,;—–、，])(?:\s+|$)/u', $slice, $m ) && mb_strlen( $m[1], 'UTF-8' ) > (int) ( $max_chars * 0.4 ) ) {
					$cut = mb_strlen( $m[1], 'UTF-8' );
				}
				// Lapis 4: Spasi kata terakhir (tidak memotong tengah kata)
				if ( $cut === false ) {
					$last_space = mb_strrpos( $slice, ' ', 0, 'UTF-8' );
					if ( $last_space !== false && $last_space > (int) ( $max_chars * 0.3 ) ) {
						$cut = $last_space;
					}
				}
				if ( $cut === false ) {
					$cut = $max_chars;
				}

				$chunks[] = trim( mb_substr( $remain, 0, $cut, 'UTF-8' ) );
				$remain   = ltrim( mb_substr( $remain, $cut, null, 'UTF-8' ) );
			}
			if ( $remain !== '' ) {
				$buffer = $remain;
			}
			continue;
		}

		$candidate = ( $buffer === '' ) ? $sent : ( $buffer . ' ' . $sent );
		if ( mb_strlen( $candidate, 'UTF-8' ) > $max_chars ) {
			$chunks[] = $buffer;
			$buffer   = $sent;
		} else {
			$buffer = $candidate;
		}
	}

	if ( $buffer !== '' ) {
		$chunks[] = $buffer;
	}

	return $chunks;
}

function idn_au_translate_chapter( $raw_title, $paragraphs, $source_lang = 'auto', $glossary = '' ) {
	$parsed  = idn_au_parse_title_subtitle( $raw_title );
	$ch_name = $parsed['name'];
	$ch_sub  = $parsed['subtitle'];
	$pairs   = idn_au_parse_glossary_pairs( $glossary );

	// Gabungkan sub-judul (jika ada) di awal antrean
	$has_sub = ( $ch_sub !== '' );
	$queue   = $has_sub ? array_merge( array( $ch_sub ), $paragraphs ) : $paragraphs;

	// Kunci istilah glosarium sebelum dikirim ke Google Translate agar tidak berubah
	$token_map = array();
	if ( ! empty( $pairs ) ) {
		foreach ( $queue as $idx => $line ) {
			foreach ( $pairs as $p_idx => $pair ) {
				$token  = 'ZXQ' . $p_idx . 'XZ';
				$quoted = preg_quote( $pair['from'], '/' );
				// Pakai Whole Word untuk huruf Latin; pencocokan langsung untuk karakter CJK (JP/CN/KR)
				if ( preg_match( '/^[\x20-\x7E]+$/', $pair['from'] ) ) {
					$regex = '/(?<![\p{L}\p{M}\p{N}_])' . $quoted . '(?![\p{L}\p{M}\p{N}_])/u';
				} else {
					$regex = '/' . $quoted . '/u';
				}
				if ( preg_match( $regex, $line ) ) {
					$line                 = preg_replace( $regex, $token, $line );
					$token_map[ $p_idx ] = $pair['to'];
				}
			}
			$queue[ $idx ] = $line;
		}
	}

	// Pecah pintar (utuh per paragraf, atau pecah di batas kalimat/kata jika 1 paragraf > 2.800 karakter)
	$max_chars = 1800;
	$units     = array();
	foreach ( $queue as $p_idx => $p_line ) {
		$parts = idn_au_smart_split_text( $p_line, $max_chars );
		foreach ( $parts as $part ) {
			$units[] = array(
				'p_idx' => $p_idx,
				'text'  => $part,
			);
		}
	}

	// Kelompokkan unit menjadi batch maksimal 2.800 karakter per permintaan
	$batches     = array();
	$curr_batch  = array();
	$curr_length = 0;

	foreach ( $units as $unit ) {
		$len = mb_strlen( $unit['text'], 'UTF-8' ) + 2;
		if ( ! empty( $curr_batch ) && ( $curr_length + $len ) > $max_chars ) {
			$batches[]   = $curr_batch;
			$curr_batch  = array();
			$curr_length = 0;
		}
		$curr_batch[] = $unit;
		$curr_length += $len;
	}
	if ( ! empty( $curr_batch ) ) {
		$batches[] = $curr_batch;
	}

	$settings  = idn_au_get_settings();
	$delay_sec = max( 0, min( 5, (int) $settings['batch_delay'] ) );
	$by_p_idx  = array();

	foreach ( $batches as $b_index => $batch_units ) {
		if ( $b_index > 0 && $delay_sec > 0 ) {
			sleep( $delay_sec );
		}
		$texts  = array_column( $batch_units, 'text' );
		$joined = implode( "\n", $texts );
		$res    = idn_au_google_translate_text( $joined, $source_lang );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$out_lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', trim( $res ) ) ), function( $v ) {
			return $v !== '';
		} ) );

		$last_unit = end( $batch_units );
		foreach ( $out_lines as $o_i => $ol ) {
			$target_p = isset( $batch_units[ $o_i ] ) ? $batch_units[ $o_i ]['p_idx'] : $last_unit['p_idx'];
			$by_p_idx[ $target_p ][] = $ol;
		}
	}

	// Gabungkan kembali potongan kalimat dari paragraf yang sama menjadi 1 paragraf utuh
	ksort( $by_p_idx );
	$translated = array();
	foreach ( $by_p_idx as $parts_arr ) {
		$translated[] = trim( implode( ' ', $parts_arr ) );
	}
	// Kembalikan token glosarium menjadi istilah terjemahan yang diinginkan
	if ( ! empty( $token_map ) ) {
		foreach ( $translated as $t_idx => $t_line ) {
			$t_line = preg_replace_callback( '/ZXQ\s*(\d+)\s*XZ/i', function( $m ) use ( $token_map ) {
				$id = (int) $m[1];
				return isset( $token_map[ $id ] ) ? $token_map[ $id ] : $m[0];
			}, $t_line );
			$translated[ $t_idx ] = $t_line;
		}
	}

	if ( $has_sub && ! empty( $translated ) ) {
		$ch_sub = array_shift( $translated );
	}

	$html_parts = array();
	foreach ( $translated as $p ) {
		if ( $p !== '' ) {
			$html_parts[] = '<p>' . esc_html( $p ) . '</p>';
		}
	}

	return array(
		'chapter_name'     => $ch_name,
		'chapter_subtitle' => $ch_sub,
		'html'             => implode( "\n\n", $html_parts ),
	);
}

/* ========================================================
   5. PENYIMPANAN KE MADARA + CEK ANTI-DUPLIKAT
   ======================================================== */
function idn_au_is_duplicate_chapter( $manga_id, $source_url, $chapter_name ) {
	global $wpdb;

	$q_table = idn_au_get_queue_table();
	$hash    = md5( strtolower( trim( $source_url ) ) );
	$in_q    = $wpdb->get_var( $wpdb->prepare(
		"SELECT id FROM {$q_table} WHERE manga_id = %d AND source_hash = %s LIMIT 1",
		$manga_id,
		$hash
	) );
	if ( $in_q ) {
		return true;
	}

	$ch_table = $wpdb->prefix . 'manga_chapters';
	$slug     = sanitize_title( $chapter_name );
	$in_ch    = $wpdb->get_var( $wpdb->prepare(
		"SELECT chapter_id FROM {$ch_table} WHERE post_id = %d AND (chapter_slug = %s OR LOWER(chapter_name) = LOWER(%s)) LIMIT 1",
		$manga_id,
		$slug,
		$chapter_name
	) );

	return ! empty( $in_ch );
}

function idn_au_publish_to_madara( $manga_id, $chapter_name, $chapter_subtitle, $html_content ) {
	global $wpdb, $wp_manga_text_type;

	$manga_id         = absint( $manga_id );
	$chapter_name     = sanitize_text_field( $chapter_name );
	$chapter_subtitle = sanitize_text_field( $chapter_subtitle );
	$chapter_slug     = sanitize_title( $chapter_name );

	if ( ! $manga_id || $chapter_name === '' || trim( $html_content ) === '' ) {
		return new WP_Error( 'invalid_data', 'Data novel, nama chapter, atau isi chapter tidak lengkap.' );
	}

	update_post_meta( $manga_id, '_wp_manga_chapter_type', 'text' );

	if ( isset( $wp_manga_text_type ) && is_object( $wp_manga_text_type ) && method_exists( $wp_manga_text_type, 'insert_chapter' ) ) {
		$args = array(
			'post_id'             => $manga_id,
			'volume_id'           => 0,
			'chapter_name'        => $chapter_name,
			'chapter_name_extend' => $chapter_subtitle,
			'chapter_slug'        => $chapter_slug,
			'chapter_content'     => $html_content,
			'chapter_metas'       => array(),
			'overwrite'           => false,
		);
		$result = $wp_manga_text_type->insert_chapter( $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	} else {
		$ch_table = $wpdb->prefix . 'manga_chapters';
		$now      = current_time( 'mysql' );
		$now_gmt  = current_time( 'mysql', 1 );

		$wpdb->insert( $ch_table, array(
			'post_id'             => $manga_id,
			'volume_id'           => 0,
			'chapter_name'        => $chapter_name,
			'chapter_name_extend' => $chapter_subtitle,
			'chapter_slug'        => $chapter_slug,
			'storage_in_use'      => 'local',
			'date'                => $now,
			'date_gmt'            => $now_gmt,
			'chapter_status'      => 1,
		) );
		$chapter_id = (int) $wpdb->insert_id;
		if ( ! $chapter_id ) {
			return new WP_Error( 'db_insert_failed', 'Gagal menyimpan baris chapter ke database Madara.' );
		}

		wp_insert_post( array(
			'post_type'    => 'chapter_text_content',
			'post_status'  => 'publish',
			'post_parent'  => $chapter_id,
			'post_name'    => $manga_id . '-' . $chapter_id,
			'post_title'   => $manga_id . '-' . $chapter_id,
			'post_content' => $html_content,
		) );
	}

	update_post_meta( $manga_id, '_latest_update', current_time( 'timestamp' ) );
	wp_update_post( array(
		'ID'                => $manga_id,
		'post_modified'     => current_time( 'mysql' ),
		'post_modified_gmt' => current_time( 'mysql', 1 ),
	) );

	return true;
}

/* ========================================================
   6. EKSEKUTOR AUTO-CRON (OPSI 2)
   ======================================================== */
function idn_au_run_cron_cycle( $only_feed_id = '' ) {
	if ( get_transient( 'idn_au_cron_lock' ) ) {
		return array( 'processed' => 0, 'message' => 'Proses sinkronisasi lain sedang berjalan. Coba 1 menit lagi.' );
	}
	set_transient( 'idn_au_cron_lock', 1, 180 );

	idn_au_maybe_install_table();
	global $wpdb;

	$feeds = get_option( IDN_AU_OPT_FEEDS, array() );
	if ( ! is_array( $feeds ) || empty( $feeds ) ) {
		delete_transient( 'idn_au_cron_lock' );
		return array( 'processed' => 0, 'message' => 'Belum ada sumber novel yang terdaftar.' );
	}

	$total_done = 0;
	$q_table    = idn_au_get_queue_table();

	foreach ( $feeds as $idx => $feed ) {
		if ( $only_feed_id !== '' && $feed['id'] !== $only_feed_id ) {
			continue;
		}
		if ( $only_feed_id === '' && empty( $feed['active'] ) ) {
			continue;
		}

		$novel_title = get_the_title( (int) $feed['manga_id'] );
		$max_per_run = max( 1, min( 5, (int) $feed['max_per_run'] ) );
		$links       = idn_au_extract_chapter_links(
			$feed['toc_url'],
			$feed['link_selector'],
			$feed['order_mode'],
			$feed['next_selector'] ?? '',
			(int) $feed['manga_id'],
			$max_per_run
		);
		if ( is_wp_error( $links ) ) {
			idn_au_add_log( 'error', "[{$novel_title}] Gagal cek daftar bab: " . $links->get_error_message() );
			continue;
		}

		$done_feed = 0;

		foreach ( $links as $item ) {
			if ( $done_feed >= $max_per_run ) {
				break;
			}
			$parsed_guess = idn_au_parse_title_subtitle( $item['title'] );
			if ( idn_au_is_duplicate_chapter( (int) $feed['manga_id'], $item['url'], $parsed_guess['name'] ) ) {
				continue;
			}

			$extracted = idn_au_extract_chapter_content(
				$item['url'],
				$feed['content_selector'],
				$feed['title_selector'],
				$feed['remove_patterns']
			);
			if ( is_wp_error( $extracted ) ) {
				idn_au_add_log( 'error', "[{$novel_title}] Gagal sedot {$item['url']}: " . $extracted->get_error_message() );
				break;
			}

			$raw_t = ! empty( $extracted['raw_title'] ) ? $extracted['raw_title'] : $item['title'];
			$tr    = idn_au_translate_chapter( $raw_t, $extracted['paragraphs'], $feed['source_lang'], $feed['glossary'] );
			if ( is_wp_error( $tr ) ) {
				idn_au_add_log( 'error', "[{$novel_title}] Gagal translate {$raw_t}: " . $tr->get_error_message() );
				break;
			}

			$pub_mode = ( $feed['publish_mode'] === 'publish' ) ? 'publish' : 'draft';
			$status   = 'draft';

			if ( $pub_mode === 'publish' ) {
				$pub = idn_au_publish_to_madara( (int) $feed['manga_id'], $tr['chapter_name'], $tr['chapter_subtitle'], $tr['html'] );
				if ( is_wp_error( $pub ) ) {
					idn_au_add_log( 'error', "[{$novel_title}] Gagal terbit {$tr['chapter_name']}: " . $pub->get_error_message() );
					break;
				}
				$status = 'published';
			}

			$wpdb->insert( $q_table, array(
				'feed_id'          => $feed['id'],
				'manga_id'         => (int) $feed['manga_id'],
				'source_url'       => $item['url'],
				'source_hash'      => md5( strtolower( trim( $item['url'] ) ) ),
				'chapter_name'     => $tr['chapter_name'],
				'chapter_subtitle' => $tr['chapter_subtitle'],
				'translated_html'  => ( $status === 'published' ) ? '' : $tr['html'],
				'status'           => $status,
				'created_at'       => current_time( 'mysql' ),
			) );

			$label = ( $status === 'published' ) ? 'Diterbitkan otomatis' : 'Disimpan ke Draft';
			idn_au_add_log( 'success', "[{$novel_title}] {$label}: {$tr['chapter_name']}" . ( $tr['chapter_subtitle'] ? ' - ' . $tr['chapter_subtitle'] : '' ) );

			$done_feed++;
			$total_done++;
		}

		$feeds[ $idx ]['last_check'] = current_time( 'Y-m-d H:i:s' );
	}

	update_option( IDN_AU_OPT_FEEDS, $feeds, false );
	delete_transient( 'idn_au_cron_lock' );

	return array(
		'processed' => $total_done,
		'message'   => $total_done > 0
			? "Berhasil memproses {$total_done} chapter baru."
			: 'Pengecekan selesai. Tidak ada chapter baru yang perlu diproses.',
	);
}
add_action( IDN_AU_CRON_HOOK, function() {
	idn_au_run_cron_cycle( '' );
} );

/* ========================================================
   7. MENU ADMIN & ENQUEUE ASET MODULAR
   ======================================================== */
add_action( 'admin_menu', function() {
	add_menu_page(
		'Auto Update Novel',
		'🤖 Auto Update',
		'manage_options',
		'idn-auto-updater',
		'idn_au_render_admin_page',
		'dashicons-update',
		27
	);
} );

add_action( 'admin_enqueue_scripts', function( $hook ) {
	if ( $hook !== 'toplevel_page_idn-auto-updater' ) {
		return;
	}
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	$css_path = $dir . '/assets/css/admin-auto-updater.css';
	$js_path  = $dir . '/assets/js/admin-auto-updater.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style( 'idn-au-css', $uri . '/assets/css/admin-auto-updater.css', array(), filemtime( $css_path ) );
	}
	if ( file_exists( $js_path ) ) {
		wp_enqueue_script( 'idn-au-js', $uri . '/assets/js/admin-auto-updater.js', array(), filemtime( $js_path ), true );
		wp_localize_script( 'idn-au-js', 'IDN_AU', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'idn_au_nonce' ),
			'feeds'   => get_option( IDN_AU_OPT_FEEDS, array() ),
		) );
	}
} );

function idn_au_render_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	$settings = idn_au_get_settings();
	$feeds    = get_option( IDN_AU_OPT_FEEDS, array() );
	$logs     = get_option( IDN_AU_OPT_LOGS, array() );
	$novels   = get_posts( array(
		'post_type'      => 'wp-manga',
		'post_status'    => array( 'publish', 'draft' ),
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
	) );

	$q_table = idn_au_get_queue_table();
	$drafts  = $wpdb->get_results( "SELECT * FROM {$q_table} WHERE status = 'draft' ORDER BY id DESC LIMIT 50" );
	$next_ts = wp_next_scheduled( IDN_AU_CRON_HOOK );
	$gt_lbl  = ( $settings['gt_mode'] === 'cloud_api' ) ? 'Google Cloud API v2' : 'Google Translate Gratis';
	?>
	<div class="wrap idn-au-wrap">
		<div class="idn-au-header">
			<div>
				<h1>🤖 Auto Update &amp; Auto Translate Novel</h1>
				<p>Sistem ganda Idnoveland: <strong>Auto-Cron Berjadwal (Opsi 2)</strong> &amp; <strong>Impor URL 1-Klik (Opsi 1)</strong> via <strong><?php echo esc_html( $gt_lbl ); ?></strong>.</p>
			</div>
			<div class="idn-au-header-actions">
				<span class="idn-au-pill">
					<?php echo $next_ts ? '⏱️ Cron berikutnya: ' . esc_html( wp_date( 'H:i:s', $next_ts ) ) : '⏸️ Cron Nonaktif'; ?>
				</span>
				<button type="button" class="button button-primary" id="idn-au-run-all-btn">▶ Jalankan Cek Sekarang</button>
			</div>
		</div>

		<div id="idn-au-notice" class="idn-au-notice" style="display:none;"></div>

		<nav class="idn-au-tabs">
			<button type="button" class="idn-au-tab is-active" data-tab="cron">🤖 Auto-Cron Berjadwal (Opsi 2)</button>
			<button type="button" class="idn-au-tab" data-tab="single">⚡ Impor URL 1-Klik (Opsi 1)</button>
			<button type="button" class="idn-au-tab" data-tab="queue">📋 Draft (<?php echo count( $drafts ); ?>) &amp; Log</button>
			<button type="button" class="idn-au-tab" data-tab="settings">⚙️ Pengaturan Google Translate</button>
		</nav>

		<!-- TAB 1: OPSI 2 (AUTO-CRON BERJADWAL) -->
		<section class="idn-au-panel is-active" id="tab-cron">
			<div class="idn-au-grid">
				<div class="idn-au-card">
					<h2>Tambah / Edit Sumber Auto-Update</h2>
					<form id="idn-au-feed-form">
						<input type="hidden" name="feed_id" id="au-feed-id" value="">

						<label>Target Novel di Idnoveland
							<select name="manga_id" id="au-manga-id" required>
								<option value="">— Pilih Novel —</option>
								<?php foreach ( $novels as $n ) : ?>
									<option value="<?php echo esc_attr( $n->ID ); ?>"><?php echo esc_html( $n->post_title ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>

						<label>URL Halaman Daftar Chapter (TOC) atau RSS Feed
							<input type="url" name="toc_url" id="au-toc-url" placeholder="https://situs-sumber.com/novel/judul-novel/" required>
						</label>

						<div class="idn-au-row-2">
							<label>Bahasa Asal
								<select name="source_lang" id="au-source-lang">
									<option value="auto">Deteksi Otomatis (Auto)</option>
									<option value="en">Inggris (en)</option>
									<option value="ja">Jepang (ja)</option>
									<option value="ko">Korea (ko)</option>
									<option value="zh-CN">China Sederhana (zh-CN)</option>
									<option value="zh-TW">China Tradisional (zh-TW)</option>
								</select>
							</label>
							<label>Mode Publikasi Otomatis
								<select name="publish_mode" id="au-publish-mode">
									<option value="draft">Simpan Draft Dulu (Disarankan)</option>
									<option value="publish">Langsung Terbitkan ke Madara</option>
								</select>
							</label>
						</div>

						<div class="idn-au-row-2">
							<label>CSS Selector Link Chapter (di halaman TOC)
								<input type="text" name="link_selector" id="au-link-selector" value=".wp-manga-chapter a, .list-chapter a" placeholder=".list-chapter li a">
							</label>
							<label>Urutan Daftar Chapter di Sumber
								<select name="order_mode" id="au-order-mode">
									<option value="reverse">Terbaru di Atas (Balikkan agar urut)</option>
									<option value="normal">Bab 1 di Atas (Urut normal)</option>
								</select>
							</label>
						</div>

						<div class="idn-au-row-2">
							<label>CSS Selector Isi Chapter
								<input type="text" name="content_selector" id="au-content-selector" value=".reading-content, .chr-c, #chapter-content" placeholder=".chr-c">
							</label>
							<label>CSS Selector Judul Chapter
								<input type="text" name="title_selector" id="au-title-selector" value="#chapter-heading, .chr-title, h1" placeholder="h1.chapter-title">
							</label>
						</div>

						<div class="idn-au-row-2">
							<label>Maks. Bab per Siklus Cron (Anti-Timeout)
								<input type="number" name="max_per_run" id="au-max-per-run" min="1" max="5" value="2">
							</label>
							<label class="idn-au-check-wrap">
								<input type="checkbox" name="active" id="au-active" value="1" checked> Aktifkan Auto-Cron untuk novel ini
							</label>
						</div>

                        <label>Selector Tombol Next Pagination TOC (opsional — agar otomatis tembus halaman 2, 3, dst.)
							<input type="text" name="next_selector" id="au-next-selector" value='//div[contains(@class,"page")]//a[contains(normalize-space(.),"Next")] | //ul[contains(@class,"pagination")]//a[contains(normalize-space(.),"Next") or @rel="next"]' placeholder='//a[normalize-space(.)="Next"]'>
						</label>
						<label>Glosarium Khusus Novel (dikunci agar tidak diterjemahkan mesin, 1 baris = <code>Istilah Asli = Terjemahan</code>)
							<textarea name="glossary" id="au-glossary" rows="3" placeholder="Sword Aura = Aura Pedang&#10;Arthur = Arthur"></textarea>
						</label>

						<label>Filter Teks Sampah / Watermark Situs Asal (opsional, 1 frasa per baris)
							<textarea name="remove_patterns" id="au-remove-patterns" rows="2" placeholder="Read latest chapters at&#10;Visit our website"></textarea>
						</label>

						<div class="idn-au-form-btns">
							<button type="button" class="button" id="idn-au-test-feed-btn">🔍 Uji Selector TOC</button>
							<button type="submit" class="button button-primary">💾 Simpan Sumber</button>
							<button type="button" class="button" id="idn-au-reset-form-btn">Reset</button>
						</div>
					</form>
					<div id="idn-au-test-result" class="idn-au-test-box" style="display:none;"></div>
				</div>

				<div class="idn-au-card">
					<h2>Daftar Novel Terdaftar Auto-Cron</h2>
					<?php if ( empty( $feeds ) ) : ?>
						<p class="idn-au-muted">Belum ada sumber novel yang didaftarkan. Tambahkan di formulir sebelah kiri.</p>
					<?php else : ?>
						<div class="idn-au-feed-list">
							<?php foreach ( $feeds as $f ) : ?>
								<div class="idn-au-feed-item">
									<div class="idn-au-feed-head">
										<strong><?php echo esc_html( get_the_title( (int) $f['manga_id'] ) ); ?></strong>
										<span class="idn-au-badge <?php echo ! empty( $f['active'] ) ? 'is-on' : 'is-off'; ?>">
											<?php echo ! empty( $f['active'] ) ? 'Aktif' : 'Jeda'; ?>
										</span>
									</div>
									<div class="idn-au-feed-meta">
										<span><?php echo esc_html( $f['source_lang'] ); ?></span> •
										<span><?php echo $f['publish_mode'] === 'publish' ? 'Langsung Terbit' : 'Simpan Draft'; ?></span> •
										<span>Cek terakhir: <?php echo ! empty( $f['last_check'] ) ? esc_html( $f['last_check'] ) : 'Belum pernah'; ?></span>
									</div>
									<div class="idn-au-feed-url"><?php echo esc_html( $f['toc_url'] ); ?></div>
									<div class="idn-au-feed-actions">
										<button type="button" class="button button-small idn-au-run-one" data-id="<?php echo esc_attr( $f['id'] ); ?>">▶ Cek &amp; Proses</button>
										<button type="button" class="button button-small idn-au-edit-feed" data-id="<?php echo esc_attr( $f['id'] ); ?>">✏️ Edit</button>
										<button type="button" class="button button-small idn-au-toggle-feed" data-id="<?php echo esc_attr( $f['id'] ); ?>"><?php echo ! empty( $f['active'] ) ? '⏸ Jeda' : '▶ Aktifkan'; ?></button>
										<button type="button" class="button button-small idn-au-del-feed" data-id="<?php echo esc_attr( $f['id'] ); ?>">🗑️ Hapus</button>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</section>

		<!-- TAB 2: OPSI 1 (IMPOR URL 1-KLIK DENGAN PRATINJAU) -->
		<section class="idn-au-panel" id="tab-single">
			<div class="idn-au-card">
				<h2>⚡ Impor &amp; Terjemahkan URL Chapter 1-Klik</h2>
				<div class="idn-au-row-2">
					<label>Target Novel
						<select id="au-s-manga">
							<option value="">— Pilih Novel —</option>
							<?php foreach ( $novels as $n ) : ?>
								<option value="<?php echo esc_attr( $n->ID ); ?>"><?php echo esc_html( $n->post_title ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label>Gunakan Profil Selector &amp; Glosarium dari Tab 1 (Opsional)
						<select id="au-s-preset">
							<option value="">— Manual —</option>
							<?php foreach ( $feeds as $f ) : ?>
								<option value="<?php echo esc_attr( $f['id'] ); ?>"><?php echo esc_html( get_the_title( (int) $f['manga_id'] ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>

				<label>URL Chapter Sumber
					<input type="url" id="au-s-url" placeholder="https://situs-sumber.com/novel/judul/chapter-28/">
				</label>

				<div class="idn-au-row-3">
					<label>Bahasa Asal
						<select id="au-s-lang">
							<option value="auto">Deteksi Otomatis (Auto)</option>
							<option value="en">Inggris (en)</option>
							<option value="ja">Jepang (ja)</option>
							<option value="ko">Korea (ko)</option>
							<option value="zh-CN">China Sederhana (zh-CN)</option>
							<option value="zh-TW">China Tradisional (zh-TW)</option>
						</select>
					</label>
					<label>CSS Selector Konten
						<input type="text" id="au-s-content-sel" value=".reading-content, .chr-c, #chapter-content">
					</label>
					<label>CSS Selector Judul
						<input type="text" id="au-s-title-sel" value="#chapter-heading, .chr-title, h1">
					</label>
				</div>

				<label>Glosarium Tambahan (Opsional, 1 baris = <code>Istilah Asli = Terjemahan</code>)
					<textarea id="au-s-glossary" rows="2" placeholder="Istilah Asli = Terjemahan"></textarea>
				</label>

				<p>
					<button type="button" class="button button-primary" id="idn-au-fetch-single-btn">⚡ Sedot &amp; Terjemahkan ke Pratinjau</button>
				</p>

				<div id="idn-au-single-preview" style="display:none; margin-top:16px; border-top:1px solid #e2e8f0; padding-top:16px;">
					<h3>Pratinjau Hasil Terjemahan (Bisa Diedit Sebelum Terbit)</h3>
					<div class="idn-au-row-2">
						<label>Nama Chapter
							<input type="text" id="au-p-name">
						</label>
						<label>Sub-judul Chapter
							<input type="text" id="au-p-sub">
						</label>
					</div>
					<label>Isi Chapter (HTML / Paragraf)
						<textarea id="au-p-html" rows="14"></textarea>
					</label>
					<p>
						<button type="button" class="button button-primary" id="idn-au-publish-single-btn">🚀 Terbitkan Chapter ke Madara</button>
					</p>
				</div>
			</div>
		</section>

		<!-- TAB 3: ANTREAN DRAFT & LOG -->
		<section class="idn-au-panel" id="tab-queue">
			<div class="idn-au-card" style="margin-bottom:16px;">
				<h2>📋 Antrean Draft Menunggu Tinjauan</h2>
				<?php if ( empty( $drafts ) ) : ?>
					<p class="idn-au-muted">Tidak ada draft menunggu persetujuan.</p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th>Novel</th>
								<th>Chapter &amp; Sub-judul</th>
								<th>Waktu</th>
								<th>Aksi</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $drafts as $d ) : ?>
								<tr id="draft-row-<?php echo esc_attr( $d->id ); ?>">
									<td><strong><?php echo esc_html( get_the_title( (int) $d->manga_id ) ); ?></strong></td>
									<td>
										<?php echo esc_html( $d->chapter_name ); ?>
										<?php if ( $d->chapter_subtitle ) : ?>
											<br><small><?php echo esc_html( $d->chapter_subtitle ); ?></small>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $d->created_at ); ?></td>
									<td>
										<button type="button" class="button button-primary button-small idn-au-pub-draft" data-id="<?php echo esc_attr( $d->id ); ?>">🚀 Terbitkan</button>
										<button type="button" class="button button-small idn-au-del-draft" data-id="<?php echo esc_attr( $d->id ); ?>">🗑️ Hapus</button>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="idn-au-card">
				<h2>🧾 Log Aktivitas Terbaru</h2>
				<?php if ( empty( $logs ) ) : ?>
					<p class="idn-au-muted">Belum ada catatan aktivitas.</p>
				<?php else : ?>
					<ul class="idn-au-log-list">
						<?php foreach ( $logs as $lg ) : ?>
							<li class="is-<?php echo esc_attr( $lg['level'] ); ?>">
								<code><?php echo esc_html( $lg['time'] ); ?></code>
								<span><?php echo esc_html( $lg['message'] ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</section>

		<!-- TAB 4: PENGATURAN GOOGLE TRANSLATE -->
		<section class="idn-au-panel" id="tab-settings">
			<div class="idn-au-card">
				<h2>⚙️ Pengaturan Google Translate &amp; Jadwal Cron</h2>
				<form id="idn-au-settings-form">
					<div class="idn-au-row-2">
						<label>Versi Google Translate
							<select name="gt_mode">
								<option value="free" <?php selected( $settings['gt_mode'], 'free' ); ?>>Gratis — Tanpa API Key (Disarankan untuk Mulai)</option>
								<option value="cloud_api" <?php selected( $settings['gt_mode'], 'cloud_api' ); ?>>Resmi — Google Cloud Translation API v2</option>
							</select>
						</label>
						<label>Bahasa Target
							<input type="text" name="target_lang" value="<?php echo esc_attr( $settings['target_lang'] ); ?>" placeholder="id">
						</label>
					</div>

					<label>Google Cloud API Key (Hanya diisi jika memilih versi Resmi / Cloud API v2)
						<input type="password" name="gt_api_key" value="<?php echo esc_attr( $settings['gt_api_key'] ); ?>" placeholder="Kosongkan jika memakai versi Gratis">
					</label>

					<div class="idn-au-row-2">
						<label>Jeda Antar-Batch Terjemahan (detik, anti-blokir 429)
							<input type="number" name="batch_delay" min="0" max="5" value="<?php echo esc_attr( $settings['batch_delay'] ); ?>">
						</label>
						<label>Interval Cek Auto-Cron
							<select name="cron_interval">
								<option value="idn_30min" <?php selected( $settings['cron_interval'], 'idn_30min' ); ?>>Setiap 30 Menit</option>
								<option value="hourly" <?php selected( $settings['cron_interval'], 'hourly' ); ?>>Setiap 1 Jam (Disarankan)</option>
								<option value="idn_2hours" <?php selected( $settings['cron_interval'], 'idn_2hours' ); ?>>Setiap 2 Jam</option>
								<option value="idn_6hours" <?php selected( $settings['cron_interval'], 'idn_6hours' ); ?>>Setiap 6 Jam</option>
							</select>
						</label>
					</div>

					<label class="idn-au-check-wrap">
						<input type="checkbox" name="cron_enabled" value="1" <?php checked( ! empty( $settings['cron_enabled'] ) ); ?>> Aktifkan Penjadwalan Auto-Cron Global
					</label>

					<p><button type="submit" class="button button-primary">💾 Simpan Pengaturan</button></p>
				</form>
			</div>
		</section>
	</div>
	<?php
}

/* ========================================================
   8. ENDPOINT AJAX ADMIN
   ======================================================== */
function idn_au_verify_admin_ajax() {
	check_ajax_referer( 'idn_au_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
}

add_action( 'wp_ajax_idn_au_save_feed', function() {
	idn_au_verify_admin_ajax();
	$feeds   = get_option( IDN_AU_OPT_FEEDS, array() );
	$feed_id = ! empty( $_POST['feed_id'] ) ? sanitize_key( wp_unslash( $_POST['feed_id'] ) ) : 'feed_' . wp_generate_password( 8, false );

	$item = array(
		'id'               => $feed_id,
		'manga_id'         => absint( $_POST['manga_id'] ?? 0 ),
		'toc_url'          => esc_url_raw( wp_unslash( $_POST['toc_url'] ?? '' ) ),
		'source_lang'      => sanitize_text_field( wp_unslash( $_POST['source_lang'] ?? 'auto' ) ),
		'publish_mode'     => ( ( $_POST['publish_mode'] ?? 'draft' ) === 'publish' ) ? 'publish' : 'draft',
		'link_selector'    => sanitize_text_field( wp_unslash( $_POST['link_selector'] ?? '' ) ),
		'next_selector'    => sanitize_text_field( wp_unslash( $_POST['next_selector'] ?? '' ) ),
		'order_mode'       => ( ( $_POST['order_mode'] ?? 'reverse' ) === 'normal' ) ? 'normal' : 'reverse',
		'content_selector' => sanitize_text_field( wp_unslash( $_POST['content_selector'] ?? '' ) ),
		'title_selector'   => sanitize_text_field( wp_unslash( $_POST['title_selector'] ?? '' ) ),
		'max_per_run'      => max( 1, min( 5, absint( $_POST['max_per_run'] ?? 2 ) ) ),
		'active'           => ! empty( $_POST['active'] ) ? 1 : 0,
		'glossary'         => sanitize_textarea_field( wp_unslash( $_POST['glossary'] ?? '' ) ),
		'remove_patterns'  => sanitize_textarea_field( wp_unslash( $_POST['remove_patterns'] ?? '' ) ),
		'last_check'       => '',
	);

	if ( ! $item['manga_id'] || empty( $item['toc_url'] ) ) {
		wp_send_json_error( array( 'message' => 'Pilih novel target dan isi URL Daftar Chapter.' ) );
	}

	$updated = false;
	foreach ( $feeds as $i => $f ) {
		if ( $f['id'] === $feed_id ) {
			$item['last_check'] = $f['last_check'] ?? '';
			$feeds[ $i ]        = $item;
			$updated            = true;
			break;
		}
	}
	if ( ! $updated ) {
		$feeds[] = $item;
	}

	update_option( IDN_AU_OPT_FEEDS, array_values( $feeds ), false );
	wp_send_json_success( array( 'message' => 'Sumber Auto-Cron berhasil disimpan.' ) );
} );

add_action( 'wp_ajax_idn_au_delete_feed', function() {
	idn_au_verify_admin_ajax();
	$id    = sanitize_key( wp_unslash( $_POST['feed_id'] ?? '' ) );
	$feeds = array_values( array_filter( get_option( IDN_AU_OPT_FEEDS, array() ), function( $f ) use ( $id ) {
		return $f['id'] !== $id;
	} ) );
	update_option( IDN_AU_OPT_FEEDS, $feeds, false );
	wp_send_json_success( array( 'message' => 'Sumber berhasil dihapus.' ) );
} );

add_action( 'wp_ajax_idn_au_toggle_feed', function() {
	idn_au_verify_admin_ajax();
	$id    = sanitize_key( wp_unslash( $_POST['feed_id'] ?? '' ) );
	$feeds = get_option( IDN_AU_OPT_FEEDS, array() );
	foreach ( $feeds as $i => $f ) {
		if ( $f['id'] === $id ) {
			$feeds[ $i ]['active'] = empty( $f['active'] ) ? 1 : 0;
			break;
		}
	}
	update_option( IDN_AU_OPT_FEEDS, $feeds, false );
	wp_send_json_success( array( 'message' => 'Status sumber diperbarui.' ) );
} );

add_action( 'wp_ajax_idn_au_test_feed', function() {
	idn_au_verify_admin_ajax();
	$toc_url    = esc_url_raw( wp_unslash( $_POST['toc_url'] ?? '' ) );
	$selector   = sanitize_text_field( wp_unslash( $_POST['link_selector'] ?? '' ) );
	$order_mode = ( ( $_POST['order_mode'] ?? 'reverse' ) === 'normal' ) ? 'normal' : 'reverse';

	$next_sel = sanitize_text_field( wp_unslash( $_POST['next_selector'] ?? '' ) );
	$links    = idn_au_extract_chapter_links( $toc_url, $selector, $order_mode, $next_sel, 0, 0 );
	if ( is_wp_error( $links ) ) {
		wp_send_json_error( array( 'message' => $links->get_error_message() ) );
	}
	wp_send_json_success( array(
		'total'  => count( $links ),
		'sample' => array_slice( $links, 0, 5 ),
	) );
} );

add_action( 'wp_ajax_idn_au_run_now', function() {
	idn_au_verify_admin_ajax();
	@set_time_limit( 180 );
	$feed_id = sanitize_key( wp_unslash( $_POST['feed_id'] ?? '' ) );
	$res     = idn_au_run_cron_cycle( $feed_id );
	wp_send_json_success( $res );
} );

add_action( 'wp_ajax_idn_au_import_single', function() {
	idn_au_verify_admin_ajax();
	@set_time_limit( 120 );

	$url      = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) );
	$c_sel    = sanitize_text_field( wp_unslash( $_POST['content_selector'] ?? '' ) );
	$t_sel    = sanitize_text_field( wp_unslash( $_POST['title_selector'] ?? '' ) );
	$lang     = sanitize_text_field( wp_unslash( $_POST['source_lang'] ?? 'auto' ) );
	$glossary = sanitize_textarea_field( wp_unslash( $_POST['glossary'] ?? '' ) );
	$remove   = sanitize_textarea_field( wp_unslash( $_POST['remove_patterns'] ?? '' ) );

	$ext = idn_au_extract_chapter_content( $url, $c_sel, $t_sel, $remove );
	if ( is_wp_error( $ext ) ) {
		wp_send_json_error( array( 'message' => $ext->get_error_message() ) );
	}

	$tr = idn_au_translate_chapter( $ext['raw_title'], $ext['paragraphs'], $lang, $glossary );
	if ( is_wp_error( $tr ) ) {
		wp_send_json_error( array( 'message' => $tr->get_error_message() ) );
	}

	wp_send_json_success( $tr );
} );

add_action( 'wp_ajax_idn_au_publish_single', function() {
	idn_au_verify_admin_ajax();
	$manga_id = absint( $_POST['manga_id'] ?? 0 );
	$name     = sanitize_text_field( wp_unslash( $_POST['chapter_name'] ?? '' ) );
	$sub      = sanitize_text_field( wp_unslash( $_POST['chapter_subtitle'] ?? '' ) );
	$html     = wp_kses_post( wp_unslash( $_POST['html'] ?? '' ) );
	$src_url  = esc_url_raw( wp_unslash( $_POST['source_url'] ?? '' ) );

	$res = idn_au_publish_to_madara( $manga_id, $name, $sub, $html );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( array( 'message' => $res->get_error_message() ) );
	}

	if ( $src_url ) {
		global $wpdb;
		$wpdb->insert( idn_au_get_queue_table(), array(
			'feed_id'          => 'single_import',
			'manga_id'         => $manga_id,
			'source_url'       => $src_url,
			'source_hash'      => md5( strtolower( trim( $src_url ) ) ),
			'chapter_name'     => $name,
			'chapter_subtitle' => $sub,
			'translated_html'  => '',
			'status'           => 'published',
			'created_at'       => current_time( 'mysql' ),
		) );
	}

	wp_send_json_success( array( 'message' => "Chapter \"{$name}\" berhasil diterbitkan ke Madara!" ) );
} );

add_action( 'wp_ajax_idn_au_publish_draft', function() {
	idn_au_verify_admin_ajax();
	global $wpdb;
	$id    = absint( $_POST['draft_id'] ?? 0 );
	$table = idn_au_get_queue_table();
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d AND status = 'draft'", $id ) );

	if ( ! $row ) {
		wp_send_json_error( array( 'message' => 'Draft tidak ditemukan.' ) );
	}

	$res = idn_au_publish_to_madara( (int) $row->manga_id, $row->chapter_name, $row->chapter_subtitle, $row->translated_html );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( array( 'message' => $res->get_error_message() ) );
	}

	$wpdb->update( $table, array( 'status' => 'published', 'translated_html' => '' ), array( 'id' => $id ) );
	wp_send_json_success( array( 'message' => "Draft \"{$row->chapter_name}\" berhasil diterbitkan." ) );
} );

add_action( 'wp_ajax_idn_au_delete_draft', function() {
	idn_au_verify_admin_ajax();
	global $wpdb;
	$id = absint( $_POST['draft_id'] ?? 0 );
	$wpdb->delete( idn_au_get_queue_table(), array( 'id' => $id ) );
	wp_send_json_success( array( 'message' => 'Draft dihapus.' ) );
} );

add_action( 'wp_ajax_idn_au_save_settings', function() {
	idn_au_verify_admin_ajax();
	$settings = array(
		'gt_mode'       => ( ( $_POST['gt_mode'] ?? 'free' ) === 'cloud_api' ) ? 'cloud_api' : 'free',
		'gt_api_key'    => sanitize_text_field( wp_unslash( $_POST['gt_api_key'] ?? '' ) ),
		'target_lang'   => sanitize_text_field( wp_unslash( $_POST['target_lang'] ?? 'id' ) ),
		'batch_delay'   => max( 0, min( 5, absint( $_POST['batch_delay'] ?? 1 ) ) ),
		'cron_enabled'  => ! empty( $_POST['cron_enabled'] ) ? 1 : 0,
		'cron_interval' => sanitize_key( wp_unslash( $_POST['cron_interval'] ?? 'hourly' ) ),
	);
	update_option( IDN_AU_OPT_SETTINGS, $settings, false );

	$ts = wp_next_scheduled( IDN_AU_CRON_HOOK );
	if ( $ts ) {
		wp_unschedule_event( $ts, IDN_AU_CRON_HOOK );
	}
	idn_au_reschedule_cron();

	wp_send_json_success( array( 'message' => 'Pengaturan Google Translate & Cron berhasil disimpan.' ) );
} );