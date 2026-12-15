<?php
/**
 * Modul Parser & Impor File Novel (.epub, .docx, .txt, .md, .html)
 * Submenu di bawah WP Admin -> Auto Update
 * Arsitektur Modular Idnoveland (madara-child)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ========================================================
   1. PENYIMPANAN SEMENTARA JOB PARSER (AMAN DI UPLOADS)
   ======================================================== */
function idn_fi_get_tmp_dir() {
	$upload = wp_upload_dir();
	$dir    = trailingslashit( $upload['basedir'] ) . 'idn-file-import';
	if ( ! file_exists( $dir ) ) {
		wp_mkdir_p( $dir );
		@file_put_contents( $dir . '/.htaccess', "Deny from all\n" );
		@file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
	}
	return $dir;
}

function idn_fi_cleanup_old_jobs() {
	$dir   = idn_fi_get_tmp_dir();
	$files = glob( $dir . '/job_*.json' );
	if ( ! is_array( $files ) ) {
		return;
	}
	$now = time();
	foreach ( $files as $f ) {
		if ( is_file( $f ) && ( $now - filemtime( $f ) ) > 6 * HOUR_IN_SECONDS ) {
			@unlink( $f );
		}
	}
}

function idn_fi_save_job( $chapters ) {
	idn_fi_cleanup_old_jobs();
	$job_id = 'job_' . wp_generate_password( 16, false );
	$path   = idn_fi_get_tmp_dir() . '/' . $job_id . '.json';
	file_put_contents( $path, wp_json_encode( $chapters, JSON_UNESCAPED_UNICODE ) );
	return $job_id;
}

function idn_fi_load_job( $job_id ) {
	$job_id = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $job_id );
	$path   = idn_fi_get_tmp_dir() . '/' . $job_id . '.json';
	if ( ! is_file( $path ) ) {
		return new WP_Error( 'job_missing', 'Sesi file sudah kedaluwarsa. Silakan unggah ulang file novel.' );
	}
	$data = json_decode( file_get_contents( $path ), true );
	return is_array( $data ) ? $data : new WP_Error( 'job_corrupt', 'Data hasil parser rusak.' );
}

/* ========================================================
   2. HELPER DETEKSI JUDUL & PEMECAH CHAPTER
   ======================================================== */
function idn_fi_parse_title( $raw_title ) {
	if ( function_exists( 'idn_au_parse_title_subtitle' ) ) {
		return idn_au_parse_title_subtitle( $raw_title );
	}
	$raw_title = trim( preg_replace( '/^[#*\s]+/', '', (string) $raw_title ) );
	if ( preg_match( '/^((?:Chapter|Ch\.?|Bab|Episode|Ep\.?|Prolog(?:ue)?|Epilog(?:ue)?|Side\s*Story)\s*[0-9]*(?:\.[0-9]+)?)\s*(?:[:\-–—|]\s*|\((.+)\)|\[(.+)\]|\s+)(.*)$/iu', $raw_title, $m ) ) {
		$ch_name = preg_replace( '/^(?:Ch\.?)\s*/i', 'Chapter ', trim( $m[1] ) );
		$sub     = ! empty( $m[2] ) ? $m[2] : ( ! empty( $m[3] ) ? $m[3] : $m[4] );
		return array( 'name' => trim( $ch_name ), 'subtitle' => trim( $sub ) );
	}
	return array( 'name' => $raw_title !== '' ? $raw_title : 'Chapter 1', 'subtitle' => '' );
}

function idn_fi_is_chapter_heading( $line ) {
	$clean = trim( preg_replace( '/^[#*\s]+|[*]+$/', '', (string) $line ) );
	if ( $clean === '' || mb_strlen( $clean, 'UTF-8' ) > 140 ) {
		return false;
	}
	return (bool) preg_match( '/^(?:Chapter|Ch\.?|Chap\.?|Bab|Episode|Ep\.?|Prolog(?:ue)?|Epilog(?:ue)?|Interlude|Side\s*Story|Extra|Bonus)\b(?:\s*#?\s*\d+(?:\.\d+)?)?/iu', $clean );
}

function idn_fi_split_lines_to_chapters( $lines, $fallback_title = 'Chapter 1' ) {
	$chapters  = array();
	$curr_head = '';
	$curr_body = array();

	foreach ( $lines as $item ) {
		$text       = is_array( $item ) ? trim( (string) $item['text'] ) : trim( (string) $item );
		$is_heading = is_array( $item ) ? ! empty( $item['is_heading'] ) : false;

		if ( $text === '' ) {
			continue;
		}
		if ( $text === '===CHAPTER===' ) {
			if ( ! empty( $curr_body ) ) {
				$chapters[] = array( 'raw_title' => $curr_head, 'paragraphs' => $curr_body );
				$curr_head  = '';
				$curr_body  = array();
			}
			continue;
		}

		if ( idn_fi_is_chapter_heading( $text ) || ( $is_heading && mb_strlen( $text, 'UTF-8' ) <= 100 && ! empty( $curr_body ) ) ) {
			if ( ! empty( $curr_body ) ) {
				$chapters[] = array( 'raw_title' => $curr_head, 'paragraphs' => $curr_body );
				$curr_body  = array();
			}
			$curr_head = $text;
		} else {
			$curr_body[] = $text;
		}
	}

	if ( ! empty( $curr_body ) ) {
		$chapters[] = array( 'raw_title' => $curr_head, 'paragraphs' => $curr_body );
	}

	$out = array();
	foreach ( $chapters as $i => $ch ) {
		$raw_t  = $ch['raw_title'] !== '' ? $ch['raw_title'] : ( count( $chapters ) === 1 ? $fallback_title : 'Chapter ' . ( $i + 1 ) );
		$parsed = idn_fi_parse_title( $raw_t );
		$out[]  = array(
			'name'       => $parsed['name'],
			'subtitle'   => $parsed['subtitle'],
			'paragraphs' => $ch['paragraphs'],
		);
	}
	return $out;
}

/* ========================================================
   3. PARSER MULTI-FORMAT: EPUB, DOCX, TXT/MD, HTML
   ======================================================== */
function idn_fi_extract_html_doc( $html_str ) {
	if ( ! class_exists( 'DOMDocument' ) ) {
		return array( 'title' => '', 'paragraphs' => array() );
	}
	libxml_use_internal_errors( true );
	$dom = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html_str, LIBXML_NOERROR | LIBXML_NOWARNING );
	libxml_clear_errors();
	$xpath = new DOMXPath( $dom );

	$junk = $xpath->query( '//script|//style|//noscript|//svg|//nav' );
	if ( $junk ) {
		$rm = array();
		foreach ( $junk as $n ) {
			$rm[] = $n;
		}
		foreach ( $rm as $n ) {
			if ( $n->parentNode ) {
				$n->parentNode->removeChild( $n );
			}
		}
	}

	$title  = '';
	$hnodes = $xpath->query( '//h1|//h2|//h3' );
	if ( $hnodes && $hnodes->length > 0 ) {
		$title = trim( preg_replace( '/\s+/u', ' ', $hnodes->item( 0 )->textContent ) );
	}
	if ( $title === '' ) {
		$tnodes = $xpath->query( '//title' );
		if ( $tnodes && $tnodes->length > 0 ) {
			$title = trim( preg_replace( '/\s+/u', ' ', $tnodes->item( 0 )->textContent ) );
		}
	}

	$paragraphs = array();
	$pnodes     = $xpath->query( '//body//p' );
	if ( $pnodes && $pnodes->length >= 2 ) {
		foreach ( $pnodes as $p ) {
			$txt = trim( preg_replace( '/\s+/u', ' ', $p->textContent ) );
			if ( $txt !== '' ) {
				$paragraphs[] = $txt;
			}
		}
	} else {
		$body_nodes = $xpath->query( '//body' );
		if ( $body_nodes && $body_nodes->length > 0 ) {
			$inner = '';
			foreach ( $body_nodes->item( 0 )->childNodes as $child ) {
				$inner .= $dom->saveHTML( $child );
			}
			$inner = preg_replace( '#<br\s*/?>#i', "\n", $inner );
			$inner = preg_replace( '#</(div|p|h[1-6]|li)>#i', "\n", $inner );
			$plain = html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			foreach ( preg_split( '/\r?\n+/', $plain ) as $ln ) {
				$ln = trim( preg_replace( '/\s+/u', ' ', $ln ) );
				if ( $ln !== '' ) {
					$paragraphs[] = $ln;
				}
			}
		}
	}

	// Buang paragraf pertama jika persis sama dengan judul
	if ( ! empty( $paragraphs ) && $title !== '' && mb_strtolower( $paragraphs[0], 'UTF-8' ) === mb_strtolower( $title, 'UTF-8' ) ) {
		array_shift( $paragraphs );
	}

	return array( 'title' => $title, 'paragraphs' => $paragraphs );
}

function idn_fi_parse_epub( $filepath ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error( 'no_zip', 'Ekstensi PHP ZipArchive tidak aktif di hosting.' );
	}
	$zip = new ZipArchive();
	if ( $zip->open( $filepath ) !== true ) {
		return new WP_Error( 'epub_open', 'Gagal membuka file EPUB. Pastikan file tidak rusak atau terenkripsi DRM.' );
	}

	$opf_path      = '';
	$container_xml = $zip->getFromName( 'META-INF/container.xml' );
	if ( $container_xml ) {
		libxml_use_internal_errors( true );
		$cxml = simplexml_load_string( $container_xml );
		libxml_clear_errors();
		if ( $cxml ) {
			$cxml->registerXPathNamespace( 'c', 'urn:oasis:names:tc:opendocument:xmlns:container' );
			$rf = $cxml->xpath( '//c:rootfile/@full-path' );
			if ( ! empty( $rf[0] ) ) {
				$opf_path = (string) $rf[0];
			}
		}
	}

	$spine_files = array();
	$base_dir    = '';

	if ( $opf_path !== '' ) {
		$opf_xml = $zip->getFromName( $opf_path );
		if ( $opf_xml ) {
			$base_dir = dirname( $opf_path );
			$base_dir = ( $base_dir === '.' || $base_dir === '' ) ? '' : trailingslashit( $base_dir );

			libxml_use_internal_errors( true );
			$dom = new DOMDocument();
			$dom->loadXML( $opf_xml );
			libxml_clear_errors();
			$xp = new DOMXPath( $dom );

			$manifest = array();
			foreach ( $xp->query( '//*[local-name()="manifest"]/*[local-name()="item"]' ) as $item ) {
				$id   = $item->getAttribute( 'id' );
				$href = rawurldecode( $item->getAttribute( 'href' ) );
				$mt   = $item->getAttribute( 'media-type' );
				if ( $id && $href && ( stripos( $mt, 'html' ) !== false || preg_match( '/\.(x?html?|xml)$/i', $href ) ) ) {
					$manifest[ $id ] = $base_dir . ltrim( $href, '/' );
				}
			}
			foreach ( $xp->query( '//*[local-name()="spine"]/*[local-name()="itemref"]' ) as $ref ) {
				$idref = $ref->getAttribute( 'idref' );
				if ( isset( $manifest[ $idref ] ) ) {
					$spine_files[] = $manifest[ $idref ];
				}
			}
		}
	}

	// Fallback jika OPF tidak standar: ambil semua file .xhtml/.html berurutan natural
	if ( empty( $spine_files ) ) {
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = $zip->getNameIndex( $i );
			if ( preg_match( '/\.(x?html?)$/i', $name ) && stripos( $name, 'nav.' ) === false && stripos( $name, 'toc.' ) === false ) {
				$spine_files[] = $name;
			}
		}
		natsort( $spine_files );
	}

	$chapters = array();
	$idx_num  = 1;

	foreach ( $spine_files as $sf ) {
		$html = $zip->getFromName( $sf );
		if ( ! $html ) {
			continue;
		}
		$ext = idn_fi_extract_html_doc( $html );
		// Lewati halaman kosong/sampul yang hampir tidak punya teks
		$char_len = mb_strlen( implode( ' ', $ext['paragraphs'] ), 'UTF-8' );
		if ( $char_len < 40 ) {
			continue;
		}

		$raw_t  = $ext['title'] !== '' ? $ext['title'] : ( 'Chapter ' . $idx_num );
		$parsed = idn_fi_parse_title( $raw_t );

		$chapters[] = array(
			'name'       => $parsed['name'],
			'subtitle'   => $parsed['subtitle'],
			'paragraphs' => $ext['paragraphs'],
		);
		$idx_num++;
	}

	$zip->close();

	if ( empty( $chapters ) ) {
		return new WP_Error( 'epub_empty', 'Tidak ada isi chapter teks yang bisa diekstrak dari EPUB ini.' );
	}
	return $chapters;
}

function idn_fi_parse_docx( $filepath, $orig_name = 'Chapter 1' ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error( 'no_zip', 'Ekstensi PHP ZipArchive tidak aktif di hosting.' );
	}
	$zip = new ZipArchive();
	if ( $zip->open( $filepath ) !== true ) {
		return new WP_Error( 'docx_open', 'Gagal membuka file DOCX.' );
	}

	$doc_xml = $zip->getFromName( 'word/document.xml' );
	$zip->close();

	if ( ! $doc_xml ) {
		return new WP_Error( 'docx_invalid', 'Struktur word/document.xml tidak ditemukan di dalam DOCX.' );
	}

	libxml_use_internal_errors( true );
	$dom = new DOMDocument();
	$dom->loadXML( $doc_xml );
	libxml_clear_errors();

	$xp = new DOMXPath( $dom );
	$xp->registerNamespace( 'w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main' );

	$lines = array();
	foreach ( $xp->query( '//w:body/w:p' ) as $p ) {
		$style_nodes = $xp->query( './w:pPr/w:pStyle/@w:val', $p );
		$style_val   = ( $style_nodes && $style_nodes->length > 0 ) ? (string) $style_nodes->item( 0 )->nodeValue : '';
		$is_heading  = (bool) preg_match( '/heading|title|judul/i', $style_val );

		$buf = '';
		foreach ( $xp->query( './/w:t|.//w:br|.//w:tab', $p ) as $node ) {
			if ( $node->localName === 'br' ) {
				$buf .= "\n";
			} elseif ( $node->localName === 'tab' ) {
				$buf .= ' ';
			} else {
				$buf .= $node->textContent;
			}
		}

		foreach ( preg_split( '/\r?\n/', $buf ) as $ln ) {
			$ln = trim( preg_replace( '/\s+/u', ' ', $ln ) );
			if ( $ln !== '' ) {
				$lines[] = array( 'text' => $ln, 'is_heading' => $is_heading );
			}
		}
	}

	$fallback = pathinfo( $orig_name, PATHINFO_FILENAME );
	$chapters = idn_fi_split_lines_to_chapters( $lines, $fallback );
	if ( empty( $chapters ) ) {
		return new WP_Error( 'docx_empty', 'Isi teks DOCX kosong.' );
	}
	return $chapters;
}

function idn_fi_parse_text_file( $filepath, $orig_name = 'Chapter 1' ) {
	$raw = file_get_contents( $filepath );
	if ( $raw === false || trim( $raw ) === '' ) {
		return new WP_Error( 'txt_empty', 'File teks kosong.' );
	}
	// Hapus UTF-8 BOM jika ada
	$raw   = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
	$lines = preg_split( '/\r?\n/', $raw );

	$fallback = pathinfo( $orig_name, PATHINFO_FILENAME );
	$chapters = idn_fi_split_lines_to_chapters( $lines, $fallback );
	if ( empty( $chapters ) ) {
		return new WP_Error( 'txt_no_ch', 'Tidak ada paragraf yang terbaca.' );
	}
	return $chapters;
}

function idn_fi_parse_html_file( $filepath, $orig_name = 'Chapter 1' ) {
	$raw = file_get_contents( $filepath );
	if ( $raw === false || trim( $raw ) === '' ) {
		return new WP_Error( 'html_empty', 'File HTML kosong.' );
	}
	$ext = idn_fi_extract_html_doc( $raw );
	if ( empty( $ext['paragraphs'] ) ) {
		return new WP_Error( 'html_no_p', 'Tidak ada paragraf cerita di file HTML.' );
	}
	$lines = $ext['paragraphs'];
	$split = idn_fi_split_lines_to_chapters( $lines, $ext['title'] ?: pathinfo( $orig_name, PATHINFO_FILENAME ) );
	return $split;
}

/* ========================================================
   4. PENERBITAN KE MADARA (DUKUNG SKIP / OVERWRITE)
   ======================================================== */
function idn_fi_publish_chapter( $manga_id, $chapter_name, $chapter_subtitle, $html_content, $dup_mode = 'skip' ) {
	global $wpdb;

	$manga_id         = absint( $manga_id );
	$chapter_name     = sanitize_text_field( $chapter_name );
	$chapter_subtitle = sanitize_text_field( $chapter_subtitle );
	$chapter_slug     = sanitize_title( $chapter_name );

	if ( ! $manga_id || $chapter_name === '' || trim( $html_content ) === '' ) {
		return new WP_Error( 'invalid', 'Novel target, nama chapter, atau isi kosong.' );
	}

	$ch_table = $wpdb->prefix . 'manga_chapters';
	$existing = $wpdb->get_row( $wpdb->prepare(
		"SELECT chapter_id FROM {$ch_table} WHERE post_id = %d AND (chapter_slug = %s OR LOWER(chapter_name) = LOWER(%s)) LIMIT 1",
		$manga_id,
		$chapter_slug,
		$chapter_name
	) );

	if ( $existing ) {
		if ( $dup_mode === 'skip' ) {
			return array( 'status' => 'skipped', 'message' => 'Sudah ada (dilewati)' );
		}
		// Mode Overwrite: timpa isi chapter lama
		$wpdb->update(
			$ch_table,
			array(
				'chapter_name'        => $chapter_name,
				'chapter_name_extend' => $chapter_subtitle,
			),
			array( 'chapter_id' => (int) $existing->chapter_id )
		);
		$content_post = $wpdb->get_var( $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'chapter_text_content' AND post_parent = %d LIMIT 1",
			(int) $existing->chapter_id
		) );
		if ( $content_post ) {
			wp_update_post( array(
				'ID'           => (int) $content_post,
				'post_content' => $html_content,
			) );
		} else {
			wp_insert_post( array(
				'post_type'    => 'chapter_text_content',
				'post_status'  => 'publish',
				'post_parent'  => (int) $existing->chapter_id,
				'post_name'    => $manga_id . '-' . (int) $existing->chapter_id,
				'post_title'   => $manga_id . '-' . (int) $existing->chapter_id,
				'post_content' => $html_content,
			) );
		}
		return array( 'status' => 'updated', 'message' => 'Isi lama ditimpa' );
	}

	if ( function_exists( 'idn_au_publish_to_madara' ) ) {
		$res = idn_au_publish_to_madara( $manga_id, $chapter_name, $chapter_subtitle, $html_content );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array( 'status' => 'published', 'message' => 'Terbit' );
	}

	return new WP_Error( 'missing_pub', 'Fungsi penerbitan Madara (admin-auto-updater.php) tidak ditemukan.' );
}

/* ========================================================
   5. SUBMENU ADMIN & HALAMAN PARSER FILE
   ======================================================== */
add_action( 'admin_menu', function() {
	add_submenu_page(
		'idn-auto-updater',
		'Impor File EPUB / DOCX',
		'📄 Impor EPUB / DOCX',
		'manage_options',
		'idn-file-importer',
		'idn_fi_render_page'
	);
}, 20 );

add_action( 'admin_enqueue_scripts', function( $hook ) {
	if ( strpos( (string) $hook, 'idn-file-importer' ) === false ) {
		return;
	}
	$dir = get_stylesheet_directory();
	$uri = get_stylesheet_directory_uri();

	$css_path = $dir . '/assets/css/admin-file-importer.css';
	$js_path  = $dir . '/assets/js/admin-file-importer.js';

	if ( file_exists( $css_path ) ) {
		wp_enqueue_style( 'idn-fi-css', $uri . '/assets/css/admin-file-importer.css', array(), filemtime( $css_path ) );
	}
	if ( file_exists( $js_path ) ) {
		wp_enqueue_script( 'idn-fi-js', $uri . '/assets/js/admin-file-importer.js', array(), filemtime( $js_path ), true );
		wp_localize_script( 'idn-fi-js', 'IDN_FI', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'idn_fi_nonce' ),
		) );
	}
} );

function idn_fi_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$novels = get_posts( array(
		'post_type'      => 'wp-manga',
		'post_status'    => array( 'publish', 'draft' ),
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
	) );
	?>
	<div class="wrap idn-fi-wrap">
		<div class="idn-fi-header">
			<h1>📄 Parser &amp; Impor File Novel (EPUB, DOCX, TXT, MD, HTML)</h1>
			<p>Unggah file novel lokal, urai otomatis per chapter, pilih mode terjemahan (termasuk mode <strong>Browser Anda</strong> yang bebas blokir IP hosting), lalu terbitkan borongan ke Madara.</p>
		</div>

		<div id="idn-fi-notice" class="idn-fi-notice" style="display:none;"></div>

		<div class="idn-fi-card">
			<h2>1. Unggah &amp; Urai File Novel</h2>
			<div class="idn-fi-row-2">
				<label>Target Novel di Idnoveland
					<select id="fi-manga-id">
						<option value="">— Pilih Novel —</option>
						<?php foreach ( $novels as $n ) : ?>
							<option value="<?php echo esc_attr( $n->ID ); ?>"><?php echo esc_html( $n->post_title ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>Pilih File (<code>.epub</code>, <code>.docx</code>, <code>.txt</code>, <code>.md</code>, <code>.html</code>)
					<input type="file" id="fi-file-input" accept=".epub,.docx,.txt,.md,.html,.htm">
				</label>
			</div>
			<p>
				<button type="button" class="button button-primary" id="fi-parse-btn">🔍 Unggah &amp; Urai Daftar Chapter</button>
			</p>
		</div>

		<div class="idn-fi-card" id="fi-workspace" style="display:none;">
			<div class="idn-fi-ws-head">
				<h2>2. Pilih Chapter &amp; Mode Terjemahan (<span id="fi-total-found">0</span> Chapter Terdeteksi)</h2>
				<div class="idn-fi-range-box">
					<span>Pilih rentang baris:</span>
					<input type="number" id="fi-range-from" min="1" value="1" style="width:72px;">
					<span>s/d</span>
					<input type="number" id="fi-range-to" min="1" value="20" style="width:72px;">
					<button type="button" class="button button-small" id="fi-apply-range">Terapkan</button>
				</div>
			</div>

			<div class="idn-fi-row-3">
				<label>Mode Terjemahan
					<select id="fi-tr-mode">
						<option value="none">Tanpa Translate (File Sudah Bahasa Indonesia)</option>
						<option value="browser">Google Translate via Browser Anda (Anti-429 IP Hosting)</option>
						<option value="server">Translate via Server WordPress</option>
					</select>
				</label>
				<label>Bahasa Asal File (jika diterjemahkan)
					<select id="fi-source-lang">
						<option value="auto">Deteksi Otomatis</option>
						<option value="en">Inggris (en)</option>
						<option value="ja">Jepang (ja)</option>
						<option value="ko">Korea (ko)</option>
						<option value="zh-CN">China Sederhana (zh-CN)</option>
					</select>
				</label>
				<label>Jika Chapter Sudah Ada
					<select id="fi-dup-mode">
						<option value="skip">Lewati (Skip)</option>
						<option value="overwrite">Timpa Isi Lama</option>
					</select>
				</label>
			</div>

			<label>Glosarium Wajib (opsional, dikunci agar tidak diterjemahkan mesin — 1 baris = <code>Istilah Asli = Terjemahan</code>)
				<textarea id="fi-glossary" rows="2" placeholder="Silas = Silas&#10;Lord Core = Inti Penguasa"></textarea>
			</label>

			<div class="idn-fi-progress-wrap" id="fi-progress-wrap" style="display:none;">
				<div class="idn-fi-progress-bar"><div id="fi-progress-fill"></div></div>
				<div id="fi-progress-text">Menyiapkan...</div>
			</div>

			<div class="idn-fi-actions-bar">
				<button type="button" class="button button-primary button-hero" id="fi-run-btn">🚀 Proses &amp; Terbitkan Chapter Terpilih</button>
				<button type="button" class="button" id="fi-stop-btn" style="display:none;">⏹ Hentikan</button>
			</div>

			<div class="idn-fi-table-scroll">
				<table class="widefat striped">
					<thead>
						<tr>
							<th style="width:34px;"><input type="checkbox" id="fi-check-all" checked></th>
							<th style="width:48px;">#</th>
							<th style="width:190px;">Nama Chapter</th>
							<th style="width:230px;">Sub-judul</th>
							<th style="width:90px;">Jumlah Kata</th>
							<th>Cuplikan Awal</th>
							<th style="width:120px;">Status</th>
						</tr>
					</thead>
					<tbody id="fi-tbody"></tbody>
				</table>
			</div>
		</div>
	</div>
	<?php
}

/* ========================================================
   6. ENDPOINT AJAX PARSER & PENERBITAN BATCH
   ======================================================== */
function idn_fi_verify_ajax() {
	check_ajax_referer( 'idn_fi_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Akses ditolak.' ), 403 );
	}
}

add_action( 'wp_ajax_idn_fi_upload_parse', function() {
	idn_fi_verify_ajax();
	@set_time_limit( 120 );

	if ( empty( $_FILES['novel_file'] ) || $_FILES['novel_file']['error'] !== UPLOAD_ERR_OK ) {
		wp_send_json_error( array( 'message' => 'File gagal diunggah. Periksa ukuran file maksimal upload PHP.' ) );
	}

	$orig_name = sanitize_file_name( $_FILES['novel_file']['name'] );
	$tmp_path  = $_FILES['novel_file']['tmp_name'];
	$ext       = strtolower( pathinfo( $orig_name, PATHINFO_EXTENSION ) );

	if ( ! in_array( $ext, array( 'epub', 'docx', 'txt', 'md', 'html', 'htm' ), true ) ) {
		wp_send_json_error( array( 'message' => 'Format file tidak didukung. Gunakan .epub, .docx, .txt, .md, atau .html.' ) );
	}

	if ( $ext === 'epub' ) {
		$parsed = idn_fi_parse_epub( $tmp_path );
	} elseif ( $ext === 'docx' ) {
		$parsed = idn_fi_parse_docx( $tmp_path, $orig_name );
	} elseif ( $ext === 'html' || $ext === 'htm' ) {
		$parsed = idn_fi_parse_html_file( $tmp_path, $orig_name );
	} else {
		$parsed = idn_fi_parse_text_file( $tmp_path, $orig_name );
	}

	if ( is_wp_error( $parsed ) ) {
		wp_send_json_error( array( 'message' => $parsed->get_error_message() ) );
	}

	$job_id  = idn_fi_save_job( $parsed );
	$preview = array();

	foreach ( $parsed as $idx => $ch ) {
		$joined    = implode( ' ', $ch['paragraphs'] );
		$words     = str_word_count( wp_strip_all_tags( $joined ) );
		$snippet   = mb_substr( $joined, 0, 110, 'UTF-8' );
		$preview[] = array(
			'idx'      => $idx,
			'name'     => $ch['name'],
			'subtitle' => $ch['subtitle'],
			'words'    => $words,
			'snippet'  => $snippet,
		);
	}

	wp_send_json_success( array(
		'job_id'   => $job_id,
		'total'    => count( $preview ),
		'chapters' => $preview,
	) );
} );

// Ambil paragraf mentah 1 chapter (dipakai untuk mode Translate via Browser)
add_action( 'wp_ajax_idn_fi_get_chapter_raw', function() {
	idn_fi_verify_ajax();
	$job_id = sanitize_key( wp_unslash( $_POST['job_id'] ?? '' ) );
	$idx    = absint( $_POST['idx'] ?? 0 );
	$job    = idn_fi_load_job( $job_id );
	if ( is_wp_error( $job ) || ! isset( $job[ $idx ] ) ) {
		wp_send_json_error( array( 'message' => 'Data chapter tidak ditemukan.' ) );
	}
	wp_send_json_success( array( 'paragraphs' => $job[ $idx ]['paragraphs'] ) );
} );

// Proses & Terbitkan 1 chapter (Mode Tanpa Translate / Server Translate / Hasil Browser Translate)
add_action( 'wp_ajax_idn_fi_publish_one', function() {
	idn_fi_verify_ajax();
	@set_time_limit( 120 );

	$job_id    = sanitize_key( wp_unslash( $_POST['job_id'] ?? '' ) );
	$idx       = absint( $_POST['idx'] ?? 0 );
	$manga_id  = absint( $_POST['manga_id'] ?? 0 );
	$ch_name   = sanitize_text_field( wp_unslash( $_POST['chapter_name'] ?? '' ) );
	$ch_sub    = sanitize_text_field( wp_unslash( $_POST['chapter_subtitle'] ?? '' ) );
	$tr_mode   = sanitize_key( wp_unslash( $_POST['tr_mode'] ?? 'none' ) );
	$lang      = sanitize_text_field( wp_unslash( $_POST['source_lang'] ?? 'auto' ) );
	$glossary  = sanitize_textarea_field( wp_unslash( $_POST['glossary'] ?? '' ) );
	$dup_mode  = ( ( $_POST['dup_mode'] ?? 'skip' ) === 'overwrite' ) ? 'overwrite' : 'skip';
	$ready_htm = isset( $_POST['ready_html'] ) ? wp_kses_post( wp_unslash( $_POST['ready_html'] ) ) : '';

	$html = '';

	if ( $tr_mode === 'browser' && trim( $ready_htm ) !== '' ) {
		$html = $ready_htm;
	} else {
		$job = idn_fi_load_job( $job_id );
		if ( is_wp_error( $job ) || ! isset( $job[ $idx ] ) ) {
			wp_send_json_error( array( 'message' => 'Data chapter tidak ditemukan.' ) );
		}
		$paragraphs = $job[ $idx ]['paragraphs'];

		if ( $tr_mode === 'server' && function_exists( 'idn_au_translate_chapter' ) ) {
			$raw_t = $ch_name . ( $ch_sub !== '' ? ': ' . $ch_sub : '' );
			$tr    = idn_au_translate_chapter( $raw_t, $paragraphs, $lang, $glossary );
			if ( is_wp_error( $tr ) ) {
				wp_send_json_error( array( 'message' => $tr->get_error_message() ) );
			}
			$ch_sub = $tr['chapter_subtitle'];
			$html   = $tr['html'];
		} else {
			$parts = array();
			foreach ( $paragraphs as $p ) {
				$parts[] = '<p>' . esc_html( $p ) . '</p>';
			}
			$html = implode( "\n\n", $parts );
		}
	}

	$res = idn_fi_publish_chapter( $manga_id, $ch_name, $ch_sub, $html, $dup_mode );
	if ( is_wp_error( $res ) ) {
		wp_send_json_error( array( 'message' => $res->get_error_message() ) );
	}
	wp_send_json_success( $res );
} );

add_action( 'wp_ajax_idn_fi_purge_cache', function() {
	idn_fi_verify_ajax();
	$manga_id = absint( $_POST['manga_id'] ?? 0 );
	if ( $manga_id ) {
		do_action( 'litespeed_purge_post', $manga_id );
	}
	wp_send_json_success( array( 'ok' => true ) );
} );