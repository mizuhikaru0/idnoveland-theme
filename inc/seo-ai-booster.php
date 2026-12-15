<?php
/**
 * Idnoveland Zero-Touch SEO & AI Search Booster (v2.0)
 * Optimasi otomatis 100% tanpa klik manual untuk:
 * - Seluruh katalog novel & arsip chapter secara massal (Auto-Sweep Cron + XML Sitemap)
 * - Setiap judul novel (Schema Book, Meta, OpenGraph, Alt Gambar)
 * - Setiap chapter (Schema Chapter, Meta unik dari isi cerita, rel=prev/next, Auto-Ping instan)
 * - Endpoint AI (/llms.txt & /llms-full.txt) + izin crawler AI di robots.txt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IDN_SEO_VERSION', '2.0.0' );

/* ========================================================
   0. AUTO-INIT & AKTIVASI OTOMATIS TANPA KLIK MANUAL
   ======================================================== */
add_action( 'init', 'idn_seo_register_endpoints', 5 );
function idn_seo_register_endpoints() {
	add_rewrite_rule( '^llms\.txt$', 'index.php?idn_llms=1', 'top' );
	add_rewrite_rule( '^llms-full\.txt$', 'index.php?idn_llms=2', 'top' );
	add_rewrite_rule( '^sitemap-idnoveland\.xml$', 'index.php?idn_sitemap=1', 'top' );

	// Otomatis flush rewrite rules 1x saat versi berubah
	if ( get_option( 'idn_seo_rewrite_ver' ) !== IDN_SEO_VERSION ) {
		flush_rewrite_rules( false );
		update_option( 'idn_seo_rewrite_ver', IDN_SEO_VERSION, false );
	}

	// Jadwalkan sapuan massal otomatis (2x sehari) untuk seluruh novel & chapter lama
	if ( ! wp_next_scheduled( 'idn_seo_mass_sweep_event' ) ) {
		wp_schedule_event( time() + 60, 'twicedaily', 'idn_seo_mass_sweep_event' );
	}
}

add_filter( 'query_vars', 'idn_seo_register_query_vars' );
function idn_seo_register_query_vars( $vars ) {
	$vars[] = 'idn_llms';
	$vars[] = 'idn_sitemap';
	return $vars;
}

/* ========================================================
   1. HELPER DATA NOVEL & CHAPTER MADARA
   ======================================================== */
function idn_seo_clean_text( $text, $max_len = 160 ) {
	$text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $text ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = preg_replace( '/\s+/u', ' ', trim( $text ) );
	if ( $max_len > 0 ) {
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) > $max_len ) {
				$text = rtrim( mb_substr( $text, 0, $max_len - 1, 'UTF-8' ) ) . '…';
			}
		} elseif ( strlen( $text ) > $max_len ) {
			$text = rtrim( substr( $text, 0, $max_len - 3 ) ) . '...';
		}
	}
	return $text;
}

function idn_seo_has_seo_plugin() {
	return (
		defined( 'WPSEO_VERSION' ) ||
		defined( 'RANK_MATH_VERSION' ) ||
		defined( 'AIOSEO_VERSION' ) ||
		defined( 'SEOPRESS_VERSION' )
	);
}

function idn_seo_get_novel_chapters_summary( $manga_id, $limit = 5 ) {
	global $wpdb;
	$table  = $wpdb->prefix . 'manga_chapters';
	$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	if ( $exists !== $table ) {
		return array( 'total' => 0, 'latest' => array() );
	}

	$total = (int) $wpdb->get_var(
		$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE post_id = %d AND chapter_status = 1", $manga_id )
	);

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT chapter_id, chapter_name, chapter_name_extend, chapter_slug, date FROM {$table} WHERE post_id = %d AND chapter_status = 1 ORDER BY chapter_id DESC LIMIT %d",
			$manga_id,
			$limit
		)
	);

	$novel_url = trailingslashit( get_permalink( $manga_id ) );
	$latest    = array();
	if ( $rows ) {
		foreach ( $rows as $r ) {
			$ch_title = trim( $r->chapter_name . ( ! empty( $r->chapter_name_extend ) ? ' - ' . $r->chapter_name_extend : '' ) );
			$latest[] = array(
				'id'   => (int) $r->chapter_id,
				'name' => $ch_title,
				'url'  => $novel_url . trailingslashit( $r->chapter_slug ),
				'date' => ! empty( $r->date ) ? mysql2date( 'c', $r->date ) : '',
			);
		}
	}

	return array(
		'total'  => $total,
		'latest' => $latest,
	);
}

/**
 * Ambil detail lengkap chapter yang sedang dibuka + chapter sebelum & sesudahnya
 */
function idn_seo_get_current_chapter_context( $manga_id ) {
	$chapter_slug = sanitize_title( (string) get_query_var( 'chapter' ) );
	if ( empty( $chapter_slug ) ) {
		return null;
	}

	static $cache = array();
	$ckey = $manga_id . ':' . $chapter_slug;
	if ( isset( $cache[ $ckey ] ) ) {
		return $cache[ $ckey ];
	}

	global $wpdb;
	$table = $wpdb->prefix . 'manga_chapters';
	$row   = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT chapter_id, chapter_name, chapter_name_extend, chapter_slug, date FROM {$table} WHERE post_id = %d AND chapter_slug = %s LIMIT 1",
			$manga_id,
			$chapter_slug
		)
	);

	if ( ! $row ) {
		$cache[ $ckey ] = null;
		return null;
	}

	$novel_url  = trailingslashit( get_permalink( $manga_id ) );
	$full_label = trim( $row->chapter_name . ( ! empty( $row->chapter_name_extend ) ? ' - ' . $row->chapter_name_extend : '' ) );

	// Ambil cuplikan paragraf awal cerita dari post_type chapter_text_content
	$content_post = get_posts( array(
		'post_type'      => 'chapter_text_content',
		'post_status'    => 'any',
		'post_parent'    => (int) $row->chapter_id,
		'posts_per_page' => 1,
		'fields'         => 'ids',
	) );
	$excerpt_text = '';
	if ( ! empty( $content_post ) ) {
		$raw_body     = get_post_field( 'post_content', $content_post[0] );
		$excerpt_text = idn_seo_clean_text( $raw_body, 155 );
	}

	// Cari chapter sebelum & sesudah berdasarkan urutan chapter_id
	$prev_row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT chapter_slug, chapter_name FROM {$table} WHERE post_id = %d AND chapter_status = 1 AND chapter_id < %d ORDER BY chapter_id DESC LIMIT 1",
			$manga_id,
			(int) $row->chapter_id
		)
	);
	$next_row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT chapter_slug, chapter_name FROM {$table} WHERE post_id = %d AND chapter_status = 1 AND chapter_id > %d ORDER BY chapter_id ASC LIMIT 1",
			$manga_id,
			(int) $row->chapter_id
		)
	);

	$cache[ $ckey ] = array(
		'id'         => (int) $row->chapter_id,
		'slug'       => $row->chapter_slug,
		'name'       => $row->chapter_name,
		'subtitle'   => (string) $row->chapter_name_extend,
		'full_label' => $full_label,
		'url'        => $novel_url . trailingslashit( $row->chapter_slug ),
		'date'       => ! empty( $row->date ) ? mysql2date( 'c', $row->date ) : get_the_date( 'c', $manga_id ),
		'excerpt'    => $excerpt_text,
		'prev_url'   => $prev_row ? $novel_url . trailingslashit( $prev_row->chapter_slug ) : '',
		'next_url'   => $next_row ? $novel_url . trailingslashit( $next_row->chapter_slug ) : '',
	);

	return $cache[ $ckey ];
}

/* ========================================================
   2. JUDUL <TITLE> OTOMATIS YANG KUAT DI NOVEL & CHAPTER
   ======================================================== */
add_filter( 'pre_get_document_title', 'idn_seo_optimize_document_title', 20 );
function idn_seo_optimize_document_title( $title ) {
	if ( is_singular( 'wp-manga' ) ) {
		$manga_id    = get_the_ID();
		$novel_title = get_the_title( $manga_id );
		$ch          = idn_seo_get_current_chapter_context( $manga_id );

		if ( $ch ) {
			return "Baca {$novel_title} {$ch['full_label']} Bahasa Indonesia - Idnoveland";
		}
		return "Baca Novel {$novel_title} Bahasa Indonesia - Idnoveland";
	}
	return $title;
}

/* ========================================================
   3. META DESCRIPTION, CANONICAL, PREV/NEXT & OPENGRAPH
   ======================================================== */
add_action( 'wp_head', 'idn_seo_inject_meta_and_links', 2 );
function idn_seo_inject_meta_and_links() {
	$site_name = 'Idnoveland';

	// Rel prev/next & canonical khusus halaman chapter agar tidak dianggap duplikat oleh Google
	if ( is_singular( 'wp-manga' ) ) {
		$manga_id = get_the_ID();
		$ch       = idn_seo_get_current_chapter_context( $manga_id );
		if ( $ch ) {
			echo '<link rel="canonical" href="' . esc_url( $ch['url'] ) . '">' . "\n";
			if ( ! empty( $ch['prev_url'] ) ) {
				echo '<link rel="prev" href="' . esc_url( $ch['prev_url'] ) . '">' . "\n";
			}
			if ( ! empty( $ch['next_url'] ) ) {
				echo '<link rel="next" href="' . esc_url( $ch['next_url'] ) . '">' . "\n";
			}
		}
	}

	// Jika plugin SEO aktif, hindari tag meta ganda di halaman non-chapter
	if ( idn_seo_has_seo_plugin() && ! ( is_singular( 'wp-manga' ) && get_query_var( 'chapter' ) ) ) {
		return;
	}

	$desc    = '';
	$title   = wp_get_document_title();
	$url     = home_url( add_query_arg( array(), $GLOBALS['wp']->request ?? '' ) );
	$image   = '';
	$og_type = 'website';

	if ( is_front_page() || is_home() ) {
		$desc = 'Baca Web Novel dan Light Novel terjemahan bahasa Indonesia terbaru dan terlengkap gratis di Idnoveland.';
	} elseif ( is_singular( 'wp-manga' ) ) {
		$manga_id    = get_the_ID();
		$novel_title = get_the_title( $manga_id );
		$image       = get_the_post_thumbnail_url( $manga_id, 'full' ) ?: '';
		$ch          = idn_seo_get_current_chapter_context( $manga_id );

		if ( $ch ) {
			$url     = $ch['url'];
			$og_type = 'article';
			$snippet = ! empty( $ch['excerpt'] ) ? ' — ' . $ch['excerpt'] : '';
			$desc    = idn_seo_clean_text( "Baca {$novel_title} {$ch['full_label']} terjemahan bahasa Indonesia gratis di Idnoveland{$snippet}", 165 );
		} else {
			$url         = get_permalink( $manga_id );
			$og_type     = 'book';
			$alt_raw     = trim( (string) get_post_meta( $manga_id, '_wp_manga_alternative', true ) );
			$genres      = wp_get_post_terms( $manga_id, 'wp-manga-genre', array( 'fields' => 'names' ) );
			$genre_str   = ( ! empty( $genres ) && ! is_wp_error( $genres ) ) ? implode( ', ', array_slice( $genres, 0, 4 ) ) : 'Fantasi, Aksi';
			$raw_excerpt = get_post_field( 'post_excerpt', $manga_id ) ?: get_post_field( 'post_content', $manga_id );
			$clean_syn   = idn_seo_clean_text( $raw_excerpt, 125 );
			$alt_part    = $alt_raw !== '' ? ' (' . idn_seo_clean_text( $alt_raw, 40 ) . ')' : '';
			$desc        = idn_seo_clean_text( "Baca novel {$novel_title}{$alt_part} bahasa Indonesia. Genre: {$genre_str}. {$clean_syn}", 165 );
		}
	} elseif ( is_tax( array( 'wp-manga-genre', 'wp-manga-tag', 'wp-manga-author' ) ) ) {
		$term = get_queried_object();
		if ( $term && ! is_wp_error( $term ) ) {
			$desc = "Kumpulan daftar novel {$term->name} terjemahan bahasa Indonesia terlengkap dan update rutin di Idnoveland.";
		}
	}

	if ( $desc !== '' ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		echo '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '">' . "\n";
		echo '<meta property="og:type" content="' . esc_attr( $og_type ) . '">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		echo '<meta property="og:url" content="' . esc_url( trailingslashit( $url ) ) . '">' . "\n";
		if ( $image !== '' ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
		}
		echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	}
}

// Perbaiki atribut alt seluruh gambar sampul novel menjadi judul novel
add_filter( 'post_thumbnail_html', 'idn_seo_fix_cover_alt', 20, 5 );
function idn_seo_fix_cover_alt( $html, $post_id, $post_thumbnail_id, $size, $attr ) {
	if ( empty( $html ) || get_post_type( $post_id ) !== 'wp-manga' ) {
		return $html;
	}
	$novel_title = get_the_title( $post_id );
	if ( empty( $novel_title ) ) {
		return $html;
	}
	$seo_alt = esc_attr( 'Sampul Novel ' . $novel_title . ' Bahasa Indonesia' );
	if ( preg_match( '/\balt=(["\'])(.*?)\1/i', $html ) ) {
		$html = preg_replace( '/\balt=(["\'])(.*?)\1/i', 'alt="' . $seo_alt . '"', $html, 1 );
	} else {
		$html = str_replace( '<img ', '<img alt="' . $seo_alt . '" ', $html );
	}
	return $html;
}

/* ========================================================
   4. JSON-LD ENTITY GRAPH (BERANDA, NOVEL & SETIAP CHAPTER)
   ======================================================== */
add_action( 'wp_head', 'idn_seo_inject_structured_data', 5 );
function idn_seo_inject_structured_data() {
	$site_name = 'Idnoveland';
	$site_url  = home_url( '/' );
	$graph     = array();

	if ( is_front_page() || is_home() ) {
		$graph[] = array(
			'@type'           => 'WebSite',
			'@id'             => $site_url . '#website',
			'url'             => $site_url,
			'name'            => $site_name,
			'alternateName'   => array( 'Idnoveland', 'IDN Novel', 'idnoveland.my.id' ),
'publisher'       => array( '@type' => 'Organization', 'name' => 'Idnoveland', 'url' => $site_url ),
			'description'     => 'Baca Web Novel dan Light Novel Terjemahan Bahasa Indonesia Terlengkap di Idnoveland.',
			'inLanguage'      => 'id-ID',
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/novel/?q={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);
	}

	if ( is_singular( 'wp-manga' ) ) {
		$manga_id    = get_the_ID();
		$novel_title = get_the_title( $manga_id );
		$novel_url   = get_permalink( $manga_id );
		$cover_url   = get_the_post_thumbnail_url( $manga_id, 'full' );
		$raw_excerpt = get_post_field( 'post_excerpt', $manga_id ) ?: get_post_field( 'post_content', $manga_id );
		$synopsis    = idn_seo_clean_text( $raw_excerpt, 480 );
		if ( empty( $synopsis ) ) {
			$synopsis = 'Baca novel ' . $novel_title . ' terjemahan bahasa Indonesia lengkap dan gratis di Idnoveland.';
		}

		$alt_raw   = (string) get_post_meta( $manga_id, '_wp_manga_alternative', true );
		$alt_names = array();
		if ( $alt_raw !== '' ) {
			foreach ( preg_split( '/[;,|\r\n]+/', $alt_raw ) as $p ) {
				$p = trim( $p );
				if ( $p !== '' && strcasecmp( $p, $novel_title ) !== 0 ) {
					$alt_names[] = $p;
				}
			}
		}

		$authors     = wp_get_post_terms( $manga_id, 'wp-manga-author', array( 'fields' => 'names' ) );
		$genres      = wp_get_post_terms( $manga_id, 'wp-manga-genre', array( 'fields' => 'names' ) );
		$tags        = wp_get_post_terms( $manga_id, 'wp-manga-tag', array( 'fields' => 'names' ) );
		$author_list = array();
		if ( ! empty( $authors ) && ! is_wp_error( $authors ) ) {
			foreach ( $authors as $a ) {
				$author_list[] = array( '@type' => 'Person', 'name' => $a );
			}
		} else {
			$author_list[] = array( '@type' => 'Organization', 'name' => $site_name );
		}

		$avg_rating  = (float) get_post_meta( $manga_id, '_manga_avarage_reviews', true );
		$total_votes = (int) get_post_meta( $manga_id, '_manga_total_votes', true );
		$ch_summary  = idn_seo_get_novel_chapters_summary( $manga_id, 5 );
		$ch_active   = idn_seo_get_current_chapter_context( $manga_id );

		$book_schema = array(
			'@type'               => array( 'Book', 'CreativeWorkSeries' ),
			'@id'                 => $novel_url . '#novel',
			'url'                 => $novel_url,
			'name'                => $novel_title,
			'headline'            => $novel_title . ' Bahasa Indonesia',
			'description'         => $synopsis,
			'inLanguage'          => 'id-ID',
			'bookFormat'          => 'https://schema.org/EBook',
			'isAccessibleForFree' => true,
			'author'              => $author_list,
			'publisher'           => array(
				'@type' => 'Organization',
				'name'  => $site_name,
				'url'   => $site_url,
			),
			'datePublished'       => get_the_date( 'c', $manga_id ),
			'dateModified'        => get_the_modified_date( 'c', $manga_id ),
		);

		if ( ! $ch_active ) {
			$book_schema['mainEntityOfPage'] = $novel_url;
		}
		if ( ! empty( $alt_names ) ) {
			$book_schema['alternateName'] = array_values( array_unique( $alt_names ) );
		}
		if ( ! empty( $cover_url ) ) {
			$book_schema['image'] = $cover_url;
		}
		if ( ! empty( $genres ) && ! is_wp_error( $genres ) ) {
			$book_schema['genre'] = array_values( $genres );
		}
		if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
			$book_schema['keywords'] = implode( ', ', $tags );
		}
		if ( $ch_summary['total'] > 0 ) {
			$book_schema['numberOfEpisodes'] = $ch_summary['total'];
		}
		if ( $avg_rating > 0 && $total_votes > 0 ) {
			$book_schema['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => round( $avg_rating, 2 ),
				'bestRating'  => 5,
				'worstRating' => 1,
				'ratingCount' => $total_votes,
			);
		}
		if ( ! empty( $ch_summary['latest'] ) ) {
			$parts_schema = array();
			foreach ( $ch_summary['latest'] as $item ) {
				$ep = array(
					'@type' => 'Chapter',
					'name'  => $novel_title . ' - ' . $item['name'],
					'url'   => $item['url'],
				);
				if ( ! empty( $item['date'] ) ) {
					$ep['datePublished'] = $item['date'];
				}
				$parts_schema[] = $ep;
			}
			$book_schema['hasPart'] = $parts_schema;
		}

		$graph[] = $book_schema;

		// Schema khusus jika sedang berada di halaman baca chapter
		if ( $ch_active ) {
			$ch_schema = array(
				'@type'               => 'Chapter',
				'@id'                 => $ch_active['url'] . '#chapter',
				'mainEntityOfPage'    => $ch_active['url'],
				'url'                 => $ch_active['url'],
				'name'                => $novel_title . ' - ' . $ch_active['full_label'],
				'headline'            => $novel_title . ' ' . $ch_active['full_label'] . ' Bahasa Indonesia',
				'description'         => ! empty( $ch_active['excerpt'] ) ? $ch_active['excerpt'] : $synopsis,
				'inLanguage'          => 'id-ID',
				'isAccessibleForFree' => true,
				'datePublished'       => $ch_active['date'],
				'dateModified'        => $ch_active['date'],
				'author'              => $author_list,
				'publisher'           => array(
					'@type' => 'Organization',
					'name'  => $site_name,
					'url'   => $site_url,
				),
				'isPartOf'            => array(
					'@id' => $novel_url . '#novel',
				),
			);
			if ( ! empty( $cover_url ) ) {
				$ch_schema['image'] = $cover_url;
			}
			$graph[] = $ch_schema;
		}

		$breadcrumbs = array(
			array( '@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => $site_url ),
			array( '@type' => 'ListItem', 'position' => 2, 'name' => 'Jelajah Novel', 'item' => home_url( '/novel/' ) ),
			array( '@type' => 'ListItem', 'position' => 3, 'name' => $novel_title, 'item' => $novel_url ),
		);
		if ( $ch_active ) {
			$breadcrumbs[] = array(
				'@type'    => 'ListItem',
				'position' => 4,
				'name'     => $ch_active['full_label'],
				'item'     => $ch_active['url'],
			);
		}
		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $breadcrumbs,
		);
	}

	if ( ! empty( $graph ) ) {
		echo "\n<!-- Idnoveland Zero-Touch AI & Search Graph -->\n";
		echo '<script type="application/ld+json">' . wp_json_encode( array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "</script>\n";
	}
}

/* ========================================================
   5. ENDPOINT /llms.txt, /llms-full.txt & /sitemap-idnoveland.xml
   ======================================================== */
add_action( 'template_redirect', 'idn_seo_render_virtual_feeds', 1 );
function idn_seo_render_virtual_feeds() {
	$llms_mode    = (int) get_query_var( 'idn_llms' );
	$sitemap_mode = (int) get_query_var( 'idn_sitemap' );

	if ( $llms_mode === 1 || $llms_mode === 2 ) {
		idn_seo_output_llms_txt( $llms_mode === 2 );
	}
	if ( $sitemap_mode === 1 ) {
		idn_seo_output_xml_sitemap();
	}
}

function idn_seo_output_llms_txt( $is_full = false ) {
	$cache_key = 'idn_llms_txt_cache_v2_' . ( $is_full ? 'full' : 'lite' );
	$output    = get_transient( $cache_key );

	if ( false === $output ) {
		$limit  = $is_full ? 500 : 150;
		$novels = get_posts( array(
			'post_type'      => 'wp-manga',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		) );

		$lines   = array();
		$lines[] = '# Idnoveland (idnoveland.my.id)';
		$lines[] = '';
		$lines[] = '> Platform baca Web Novel dan Light Novel terjemahan Bahasa Indonesia gratis dengan glosarium pembaca dan daftar chapter terstruktur.';
		$lines[] = '';
		$lines[] = '- Beranda: ' . home_url( '/' );
		$lines[] = '- Katalog Novel: ' . home_url( '/novel/' );
		$lines[] = '- Sitemap Lengkap (Novel & Chapter): ' . home_url( '/sitemap-idnoveland.xml' );
		$lines[] = '- Katalog AI Lengkap: ' . home_url( '/llms-full.txt' );
		$lines[] = '';
		$lines[] = '## Koleksi Novel Terjemahan Bahasa Indonesia (' . count( $novels ) . ' Judul)';
		$lines[] = '';

		foreach ( $novels as $novel ) {
			$nid       = $novel->ID;
			$ntitle    = get_the_title( $nid );
			$nurl      = get_permalink( $nid );
			$alt       = trim( (string) get_post_meta( $nid, '_wp_manga_alternative', true ) );
			$status    = get_post_meta( $nid, '_wp_manga_status', true );
			$st_label  = ( $status === 'end' ) ? 'Tamat' : ( ( $status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
			$genres    = wp_get_post_terms( $nid, 'wp-manga-genre', array( 'fields' => 'names' ) );
			$genre_str = ( ! empty( $genres ) && ! is_wp_error( $genres ) ) ? implode( ', ', $genres ) : '-';
			$ch_info   = idn_seo_get_novel_chapters_summary( $nid, $is_full ? 3 : 1 );
			$raw_syn   = get_post_field( 'post_excerpt', $nid ) ?: get_post_field( 'post_content', $nid );
			$syn       = idn_seo_clean_text( $raw_syn, $is_full ? 300 : 140 );

			$entry = "- [{$ntitle}]({$nurl})";
			if ( $alt !== '' ) {
				$entry .= " | Judul Alternatif: {$alt}";
			}
			$entry .= " | Status: {$st_label} ({$ch_info['total']} Chapter) | Genre: {$genre_str}";
			if ( ! empty( $ch_info['latest'][0] ) ) {
				$entry .= " | Terbaru: [{$ch_info['latest'][0]['name']}]({$ch_info['latest'][0]['url']})";
			}
			if ( $syn !== '' ) {
				$entry .= " — {$syn}";
			}
			$lines[] = $entry;
		}

		$output = implode( "\n", $lines ) . "\n";
		set_transient( $cache_key, $output, 6 * HOUR_IN_SECONDS );
	}

	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: all' );
	echo $output;
	exit;
}

function idn_seo_output_xml_sitemap() {
	$cache_key = 'idn_xml_sitemap_cache_v2';
	$xml       = get_transient( $cache_key );

	if ( false === $xml ) {
		global $wpdb;
		$ch_table = $wpdb->prefix . 'manga_chapters';
		$novels   = get_posts( array(
			'post_type'      => 'wp-manga',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		) );

		$out   = array();
		$out[] = '<?xml version="1.0" encoding="UTF-8"?>';
		$out[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

		// Beranda & Katalog
		$out[] = '<url><loc>' . esc_url( home_url( '/' ) ) . '</loc><changefreq>hourly</changefreq><priority>1.0</priority></url>';
		$out[] = '<url><loc>' . esc_url( home_url( '/novel/' ) ) . '</loc><changefreq>hourly</changefreq><priority>0.9</priority></url>';

		$novel_permalinks = array();
		foreach ( $novels as $n ) {
			$nurl = trailingslashit( get_permalink( $n->ID ) );
			$novel_permalinks[ (int) $n->ID ] = $nurl;
			$lastmod = get_the_modified_date( 'c', $n->ID );
			$out[]   = '<url><loc>' . esc_url( $nurl ) . '</loc><lastmod>' . esc_html( $lastmod ) . '</lastmod><changefreq>daily</changefreq><priority>0.85</priority></url>';
		}

		// Seluruh chapter aktif dari semua novel (maks 25.000 URL sesuai standar sitemap tunggal)
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) );
		if ( $exists === $ch_table ) {
			$chapters = $wpdb->get_results(
				"SELECT post_id, chapter_slug, date FROM {$ch_table} WHERE chapter_status = 1 ORDER BY chapter_id DESC LIMIT 25000"
			);
			if ( $chapters ) {
				foreach ( $chapters as $c ) {
					$pid = (int) $c->post_id;
					if ( empty( $novel_permalinks[ $pid ] ) ) {
						continue;
					}
					$curl = $novel_permalinks[ $pid ] . trailingslashit( $c->chapter_slug );
					$cmod = ! empty( $c->date ) ? mysql2date( 'c', $c->date ) : '';
					$line = '<url><loc>' . esc_url( $curl ) . '</loc>';
					if ( $cmod !== '' ) {
						$line .= '<lastmod>' . esc_html( $cmod ) . '</lastmod>';
					}
					$line .= '<changefreq>weekly</changefreq><priority>0.7</priority></url>';
					$out[] = $line;
				}
			}
		}

		$out[] = '</urlset>';
		$xml   = implode( "\n", $out );
		set_transient( $cache_key, $xml, 6 * HOUR_IN_SECONDS );
	}

	status_header( 200 );
	header( 'Content-Type: application/xml; charset=utf-8' );
	header( 'X-Robots-Tag: all' );
	echo $xml;
	exit;
}

add_filter( 'robots_txt', 'idn_seo_enhance_robots_txt', 99, 2 );
function idn_seo_enhance_robots_txt( $output, $public ) {
	if ( '0' === (string) $public ) {
		return $output;
	}
	$extra  = "\n# Idnoveland Search & AI Crawlers\n";
	$extra .= "User-agent: OAI-SearchBot\nAllow: /\n\n";
	$extra .= "User-agent: GPTBot\nAllow: /\n\n";
	$extra .= "User-agent: PerplexityBot\nAllow: /\n\n";
	$extra .= "User-agent: ClaudeBot\nAllow: /\n\n";
	$extra .= "User-agent: Google-Extended\nAllow: /\n\n";
	$extra .= 'Sitemap: ' . home_url( '/sitemap-idnoveland.xml' ) . "\n";
	$extra .= 'LLMs-Txt: ' . home_url( '/llms.txt' ) . "\n";
	return $output . $extra;
}

/* ========================================================
   6. AUTO-PING INSTAN (SETIAP NOVEL & CHAPTER BARU) + SAPUAN MASSAL
   ======================================================== */
function idn_seo_get_indexnow_key() {
	$key = get_option( 'idn_indexnow_api_key', '' );
	if ( empty( $key ) || strlen( $key ) < 16 ) {
		$key = wp_generate_password( 32, false, false );
		update_option( 'idn_indexnow_api_key', $key, false );
	}
	return $key;
}

add_action( 'template_redirect', 'idn_seo_serve_indexnow_key_file', 1 );
function idn_seo_serve_indexnow_key_file() {
	$req_path = trim( parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
	$key      = idn_seo_get_indexnow_key();
	if ( $req_path === $key . '.txt' ) {
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo $key;
		exit;
	}
}

function idn_seo_clear_feed_caches() {
	delete_transient( 'idn_llms_txt_cache_v2_lite' );
	delete_transient( 'idn_llms_txt_cache_v2_full' );
	delete_transient( 'idn_xml_sitemap_cache_v2' );
}

function idn_seo_ping_urls( $urls ) {
	$urls = array_values( array_unique( array_filter( (array) $urls ) ) );
	if ( empty( $urls ) ) {
		return;
	}

	idn_seo_clear_feed_caches();

	// Pecah per 500 URL jika pengiriman massal
	$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$key  = idn_seo_get_indexnow_key();

	foreach ( array_chunk( $urls, 500 ) as $batch ) {
		wp_remote_post( 'https://api.indexnow.org/indexnow', array(
			'timeout'  => 5,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'     => wp_json_encode( array(
				'host'        => $host,
				'key'         => $key,
				'keyLocation' => home_url( '/' . $key . '.txt' ),
				'urlList'     => $batch,
			) ),
		) );
	}
}

// 1) Pemicu otomatis saat novel diterbitkan / diperbarui
add_action( 'save_post_wp-manga', 'idn_seo_on_novel_saved', 25, 3 );
function idn_seo_on_novel_saved( $post_id, $post, $update ) {
	if ( wp_is_post_revision( $post_id ) || $post->post_status !== 'publish' ) {
		return;
	}
	$lock = 'idn_ping_novel_' . $post_id;
	if ( get_transient( $lock ) ) {
		return;
	}
	set_transient( $lock, 1, 5 * MINUTE_IN_SECONDS );

	$novel_url = get_permalink( $post_id );
	$ch_info   = idn_seo_get_novel_chapters_summary( $post_id, 2 );
	$urls      = array( $novel_url, home_url( '/' ) );
	foreach ( $ch_info['latest'] as $c ) {
		$urls[] = $c['url'];
	}
	idn_seo_ping_urls( $urls );
}

// 2) Pemicu otomatis setiap kali isi chapter baru dimasukkan (Quick Publish, Auto-Updater, File Importer, Madara)
add_action( 'save_post_chapter_text_content', 'idn_seo_on_chapter_content_saved', 25, 3 );
function idn_seo_on_chapter_content_saved( $post_id, $post, $update ) {
	if ( wp_is_post_revision( $post_id ) || empty( $post->post_parent ) ) {
		return;
	}
	global $wpdb;
	$chapter_id = (int) $post->post_parent;
	$ch_table   = $wpdb->prefix . 'manga_chapters';
	$ch_row     = $wpdb->get_row(
		$wpdb->prepare( "SELECT post_id, chapter_slug FROM {$ch_table} WHERE chapter_id = %d LIMIT 1", $chapter_id )
	);
	if ( ! $ch_row || empty( $ch_row->post_id ) ) {
		return;
	}

	$manga_id  = (int) $ch_row->post_id;
	$novel_url = trailingslashit( get_permalink( $manga_id ) );
	$ch_url    = $novel_url . trailingslashit( $ch_row->chapter_slug );

	idn_seo_ping_urls( array( $ch_url, $novel_url, home_url( '/' ) ) );
}

// 3) Sapuan massal otomatis di latar belakang (mengindeks seluruh novel & chapter lama bertahap tanpa beban server)
add_action( 'idn_seo_mass_sweep_event', 'idn_seo_run_automated_mass_sweep' );
function idn_seo_run_automated_mass_sweep() {
	global $wpdb;
	$ch_table = $wpdb->prefix . 'manga_chapters';
	$exists   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) );
	if ( $exists !== $ch_table ) {
		return;
	}

	$offset     = (int) get_option( 'idn_seo_sweep_offset', 0 );
	$batch_size = 250;

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT post_id, chapter_slug FROM {$ch_table} WHERE chapter_status = 1 ORDER BY chapter_id ASC LIMIT %d OFFSET %d",
			$batch_size,
			$offset
		)
	);

	if ( empty( $rows ) ) {
		// Sudah sampai chapter paling akhir -> ulangi siklus dari awal pada jadwal berikutnya
		update_option( 'idn_seo_sweep_offset', 0, false );
		idn_seo_clear_feed_caches();
		return;
	}

	$urls        = array( home_url( '/' ), home_url( '/novel/' ) );
	$novel_cache = array();

	foreach ( $rows as $r ) {
		$pid = (int) $r->post_id;
		if ( ! isset( $novel_cache[ $pid ] ) ) {
			$perm = get_permalink( $pid );
			$novel_cache[ $pid ] = $perm ? trailingslashit( $perm ) : '';
			if ( $novel_cache[ $pid ] !== '' ) {
				$urls[] = $novel_cache[ $pid ];
			}
		}
		if ( $novel_cache[ $pid ] !== '' ) {
			$urls[] = $novel_cache[ $pid ] . trailingslashit( $r->chapter_slug );
		}
	}

	idn_seo_ping_urls( $urls );
	update_option( 'idn_seo_sweep_offset', $offset + count( $rows ), false );
}

/* ========================================================
   7. AUTO-KEYWORD REINFORCEMENT PER JUDUL NOVEL (ON-PAGE & ENTITY)
   ======================================================== */
function idn_seo_generate_novel_keywords( $manga_id ) {
	$title   = trim( get_the_title( $manga_id ) );
	$alt_raw = trim( (string) get_post_meta( $manga_id, '_wp_manga_alternative', true ) );
	$type    = trim( (string) get_post_meta( $manga_id, '_wp_manga_type', true ) );
	$status  = get_post_meta( $manga_id, '_wp_manga_status', true );
	$genres  = wp_get_post_terms( $manga_id, 'wp-manga-genre', array( 'fields' => 'names' ) );
	$tags    = wp_get_post_terms( $manga_id, 'wp-manga-tag', array( 'fields' => 'names' ) );
	$authors = wp_get_post_terms( $manga_id, 'wp-manga-author', array( 'fields' => 'names' ) );

	$format_label = ( $type !== '' ) ? $type : 'Web Novel';
	$keywords     = array(
		$title,
		"Baca {$title}",
		"Baca {$title} Bahasa Indonesia",
		"{$title} Sub Indo",
		"{$title} Indo",
		"{$title} {$format_label}",
		"{$title} Chapter Terbaru",
		"Novel {$title}",
	);

	if ( $status === 'end' ) {
		$keywords[] = "{$title} Tamat";
		$keywords[] = "Baca {$title} Lengkap";
	}

	if ( $alt_raw !== '' ) {
		$alts = array_slice( preg_split( '/[;,|\r\n]+/', $alt_raw ), 0, 3 );
		foreach ( $alts as $a ) {
			$a = trim( $a );
			if ( $a !== '' && strcasecmp( $a, $title ) !== 0 ) {
				$keywords[] = $a;
				$keywords[] = "Baca {$a} Indo";
			}
		}
	}

	if ( ! empty( $genres ) && ! is_wp_error( $genres ) ) {
		foreach ( array_slice( $genres, 0, 3 ) as $g ) {
			$keywords[] = "Novel {$g} Bahasa Indonesia";
			$keywords[] = "{$title} {$g}";
		}
	}
	if ( ! empty( $tags ) && ! is_wp_error( $tags ) ) {
		foreach ( array_slice( $tags, 0, 5 ) as $t ) {
			$keywords[] = $t;
		}
	}
	if ( ! empty( $authors ) && ! is_wp_error( $authors ) ) {
		foreach ( array_slice( $authors, 0, 2 ) as $au ) {
			$keywords[] = "Karya {$au}";
		}
	}

	$keywords[] = 'Baca Novel Bahasa Indonesia';
	$keywords[] = 'Idnoveland';

	return array_values( array_unique( array_filter( $keywords ) ) );
}

add_action( 'wp_head', 'idn_seo_inject_novel_meta_keywords', 3 );
function idn_seo_inject_novel_meta_keywords() {
	if ( ! is_singular( 'wp-manga' ) ) {
		return;
	}
	$manga_id = get_the_ID();
	$kw_list  = idn_seo_generate_novel_keywords( $manga_id );
	$ch       = function_exists( 'idn_seo_get_current_chapter_context' ) ? idn_seo_get_current_chapter_context( $manga_id ) : null;

	if ( $ch ) {
		$novel_title = get_the_title( $manga_id );
		array_unshift(
			$kw_list,
			"{$novel_title} {$ch['full_label']}",
			"Baca {$novel_title} {$ch['full_label']} Bahasa Indonesia"
		);
		$kw_list = array_values( array_unique( $kw_list ) );
	}

	echo '<meta name="keywords" content="' . esc_attr( implode( ', ', array_slice( $kw_list, 0, 22 ) ) ) . '">' . "\n";
}

add_filter( 'the_content', 'idn_seo_reinforce_novel_synopsis_keywords', 25 );
function idn_seo_reinforce_novel_synopsis_keywords( $content ) {
	if ( ! is_singular( 'wp-manga' ) || ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( get_query_var( 'chapter' ) ) {
		return $content;
	}

	$manga_id = get_the_ID();
	$title    = get_the_title( $manga_id );
	$alt_raw  = trim( (string) get_post_meta( $manga_id, '_wp_manga_alternative', true ) );
	$genres   = wp_get_post_terms( $manga_id, 'wp-manga-genre', array( 'fields' => 'names' ) );
	$tags     = wp_get_post_terms( $manga_id, 'wp-manga-tag', array( 'fields' => 'names' ) );
	$status   = get_post_meta( $manga_id, '_wp_manga_status', true );
	$st_text  = ( $status === 'end' ) ? 'sudah tamat (completed)' : 'masih berlanjut (ongoing)';

	$alt_phrase = '';
	if ( $alt_raw !== '' ) {
		$first_alts = array_slice( array_map( 'trim', preg_split( '/[;,|\r\n]+/', $alt_raw ) ), 0, 2 );
		$first_alts = array_filter( $first_alts );
		if ( ! empty( $first_alts ) ) {
			$alt_phrase = ' atau dikenal juga sebagai <em>' . esc_html( implode( ' / ', $first_alts ) ) . '</em>';
		}
	}

	$genre_phrase = ( ! empty( $genres ) && ! is_wp_error( $genres ) )
		? ' bergenre <strong>' . esc_html( implode( ', ', array_slice( $genres, 0, 4 ) ) ) . '</strong>'
		: '';

	$tag_phrase = ( ! empty( $tags ) && ! is_wp_error( $tags ) )
		? ' dengan tema <span>' . esc_html( implode( ', ', array_slice( $tags, 0, 6 ) ) ) . '</span>'
		: '';

	$note  = '<p class="idn-seo-context-note" style="margin-top:14px;padding-top:10px;border-top:1px dashed rgba(148,163,184,.35);font-size:.9em;opacity:.85;line-height:1.6;">';
	$note .= 'Baca terjemahan bahasa Indonesia novel <strong>' . esc_html( $title ) . '</strong>' . $alt_phrase . $genre_phrase . $tag_phrase . '. ';
	$note .= 'Cerita ini saat ini berstatus ' . esc_html( $st_text ) . ' dan dapat dibaca gratis per chapter di <strong>Idnoveland</strong>.';
	$note .= '</p>';

	return $content . $note;
}

add_action( 'wp_footer', 'idn_seo_inject_chapter_internal_anchor', 30 );
function idn_seo_inject_chapter_internal_anchor() {
	if ( ! is_singular( 'wp-manga' ) || ! get_query_var( 'chapter' ) ) {
		return;
	}
	$manga_id  = get_the_ID();
	$title     = get_the_title( $manga_id );
	$novel_url = get_permalink( $manga_id );
	?>
	<script id="idn-seo-chapter-anchor-js">
	document.addEventListener('DOMContentLoaded', function() {
		var box = document.querySelector('.reading-content');
		if (!box || box.querySelector('.idn-seo-ch-hub')) return;
		var p = document.createElement('p');
		p.className = 'idn-seo-ch-hub';
		p.style.cssText = 'margin:24px 0 8px;padding:10px 14px;border-radius:10px;background:rgba(148,163,184,.12);font-size:13px;line-height:1.5;text-align:center;';
		p.innerHTML = 'Kembali ke indeks <a href="<?php echo esc_url( $novel_url ); ?>" style="font-weight:700;text-decoration:underline;">Daftar Chapter Novel <?php echo esc_js( $title ); ?> Bahasa Indonesia</a>';
		box.appendChild(p);
	});
	</script>
	<?php
}

