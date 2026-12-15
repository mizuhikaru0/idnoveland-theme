<?php
/**
 * Modul Smart Rekomendasi Serupa - Idnoveland
 * Menggantikan blok "YOU MAY ALSO LIKE" bawaan Madara dengan rekomendasi cerdas,
 * bebas tanggal, tab kurasi, tombol acak, mode grid/geser, & Quick Preview.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deteksi apakah sedang berada di halaman Info Novel (bukan halaman baca chapter).
 */
function idn_is_smart_related_page() {
	return is_singular( 'wp-manga' ) && ! get_query_var( 'chapter' );
}

/**
 * Tambahkan class body sejak dari server agar blok .related-manga lama tidak berkedip (anti-FOUC).
 */
add_filter( 'body_class', function( $classes ) {
	if ( idn_is_smart_related_page() ) {
		$classes[] = 'idn-has-smart-related';
	}
	return $classes;
} );

/**
 * Muat CSS & JS modul khusus di halaman Info Novel.
 */
add_action( 'wp_enqueue_scripts', function() {
	if ( ! idn_is_smart_related_page() ) {
		return;
	}

	$dir_uri  = get_stylesheet_directory_uri();
	$dir_path = get_stylesheet_directory();

	$css_file = $dir_path . '/assets/css/smart-related.css';
	$js_file  = $dir_path . '/assets/js/smart-related.js';

	if ( file_exists( $css_file ) ) {
		wp_enqueue_style(
			'idn-smart-related-css',
			$dir_uri . '/assets/css/smart-related.css',
			array(),
			filemtime( $css_file )
		);
	}

	if ( file_exists( $js_file ) ) {
		wp_enqueue_script(
			'idn-smart-related-js',
			$dir_uri . '/assets/js/smart-related.js',
			array(),
			filemtime( $js_file ),
			true
		);
	}
}, 30 );

/**
 * Susun data rekomendasi cerdas dalam 1 batch query ringan & cetak kontainer di footer.
 */
add_action( 'wp_footer', 'idn_render_smart_related_section', 24 );
function idn_render_smart_related_section() {
	if ( ! idn_is_smart_related_page() ) {
		return;
	}

	global $wpdb;

	$current_id = get_queried_object_id();
	if ( ! $current_id ) {
		return;
	}

	$catalog_url = get_post_type_archive_link( 'wp-manga' ) ?: home_url( '/novel/' );

	// Ambil profil taksonomi novel yang sedang dibuka (termasuk slug Genre & Tag untuk pencocokan perilaku)
	$curr_post    = get_post( $current_id );
	$curr_genres  = wp_get_post_terms( $current_id, 'wp-manga-genre', array( 'fields' => 'all' ) );
	$curr_tags    = wp_get_post_terms( $current_id, 'wp-manga-tag', array( 'fields' => 'all' ) );
	$curr_authors = wp_get_post_terms( $current_id, 'wp-manga-author', array( 'fields' => 'ids' ) );

	$curr_genre_ids   = ( ! empty( $curr_genres ) && ! is_wp_error( $curr_genres ) ) ? wp_list_pluck( $curr_genres, 'term_id' ) : array();
	$curr_genre_slugs = ( ! empty( $curr_genres ) && ! is_wp_error( $curr_genres ) ) ? wp_list_pluck( $curr_genres, 'slug' ) : array();
	$curr_tag_ids     = ( ! empty( $curr_tags ) && ! is_wp_error( $curr_tags ) ) ? wp_list_pluck( $curr_tags, 'term_id' ) : array();
	$curr_tag_slugs   = ( ! empty( $curr_tags ) && ! is_wp_error( $curr_tags ) ) ? wp_list_pluck( $curr_tags, 'slug' ) : array();
	$curr_author_ids  = ( ! empty( $curr_authors ) && ! is_wp_error( $curr_authors ) ) ? $curr_authors : array();

	// Tautan tombol Jelajah mengarah ke genre utama novel ini jika tersedia
	$explore_url = $catalog_url;
	if ( ! empty( $curr_genres ) && ! is_wp_error( $curr_genres ) ) {
		$primary_genre = reset( $curr_genres );
		$explore_url   = add_query_arg( array( 'g_in[]' => $primary_genre->slug ), $catalog_url );
	}

	// Ambil kandidat novel (maks 60 novel terbaru agar tetap ringan di memori)
	$candidates = get_posts( array(
		'post_type'              => 'wp-manga',
		'post_status'            => 'publish',
		'posts_per_page'         => 60,
		'post__not_in'           => array( $current_id ),
		'no_found_rows'          => true,
		'update_post_meta_cache' => true,
		'update_post_term_cache' => true,
	) );

	if ( empty( $candidates ) ) {
		return;
	}

	$cand_ids = wp_list_pluck( $candidates, 'ID' );

	// Batch query jumlah chapter & chapter pertama (maks 2 query ringan)
	$ch_table      = $wpdb->prefix . 'manga_chapters';
	$ch_count_map  = array();
	$first_ch_map  = array();
	$has_ch_table  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) === $ch_table );

	if ( $has_ch_table && ! empty( $cand_ids ) ) {
		$placeholders = implode( ',', array_fill( 0, count( $cand_ids ), '%d' ) );

		$count_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, COUNT(*) AS total_ch FROM `{$ch_table}` WHERE post_id IN ({$placeholders}) GROUP BY post_id",
				...$cand_ids
			)
		);
		foreach ( (array) $count_rows as $row ) {
			$ch_count_map[ (int) $row->post_id ] = (int) $row->total_ch;
		}

		$first_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c1.post_id, c1.chapter_slug, c1.chapter_name
				 FROM `{$ch_table}` c1
				 INNER JOIN (
					SELECT post_id, MIN(chapter_id) AS min_cid
					FROM `{$ch_table}`
					WHERE post_id IN ({$placeholders})
					GROUP BY post_id
				 ) c2 ON c1.post_id = c2.post_id AND c1.chapter_id = c2.min_cid",
				...$cand_ids
			)
		);
		foreach ( (array) $first_rows as $frow ) {
			$first_ch_map[ (int) $frow->post_id ] = array(
				'slug' => $frow->chapter_slug,
				'name' => $frow->chapter_name,
			);
		}
	}

	$items = array();
	foreach ( $candidates as $post_obj ) {
		$pid       = (int) $post_obj->ID;
		$novel_url = get_permalink( $pid );
		$cover_url = get_the_post_thumbnail_url( $pid, 'medium_large' ) ?: get_the_post_thumbnail_url( $pid, 'medium' ) ?: '';

		$st_raw   = get_post_meta( $pid, '_wp_manga_status', true );
		$st_label = ( $st_raw === 'end' ) ? 'Tamat' : ( ( $st_raw === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
		$st_key   = ( $st_raw === 'end' ) ? 'completed' : ( ( $st_raw === 'on-hold' ) ? 'hiatus' : 'ongoing' );

		$avg_rating   = (float) get_post_meta( $pid, '_manga_avarage_reviews', true );
		$reviews_raw  = get_post_meta( $pid, '_manga_reviews', true );
		$review_count = is_array( $reviews_raw ) ? count( $reviews_raw ) : 0;
		$views        = (int) get_post_meta( $pid, '_wp_manga_views', true );
		$total_ch     = isset( $ch_count_map[ $pid ] ) ? $ch_count_map[ $pid ] : 0;

		$first_ch_url  = '';
		$first_ch_name = '';
		if ( isset( $first_ch_map[ $pid ] ) && ! empty( $first_ch_map[ $pid ]['slug'] ) ) {
			$first_ch_url  = trailingslashit( $novel_url ) . $first_ch_map[ $pid ]['slug'] . '/';
			$first_ch_name = $first_ch_map[ $pid ]['name'];
		}

		// Hitung irisan Genre, Tag, dan Author
		$p_genres      = get_the_terms( $pid, 'wp-manga-genre' );
		$p_tags        = get_the_terms( $pid, 'wp-manga-tag' );
		$p_authors     = get_the_terms( $pid, 'wp-manga-author' );

	$shared_genres = 0;
		$genre_list    = array();
		$genre_slugs   = array();
		if ( ! empty( $p_genres ) && ! is_wp_error( $p_genres ) ) {
			foreach ( $p_genres as $g ) {
				$is_match = in_array( (int) $g->term_id, array_map( 'intval', $curr_genre_ids ), true );
				if ( $is_match ) {
					$shared_genres++;
				}
				$genre_slugs[] = $g->slug;
				$genre_list[]  = array(
					'slug'  => $g->slug,
					'name'  => $g->name,
					'match' => $is_match,
				);
			}
			usort( $genre_list, function( $a, $b ) {
				return (int) $b['match'] - (int) $a['match'];
			} );
		}

		$shared_tags = 0;
		$tag_list    = array();
		$tag_slugs   = array();
		if ( ! empty( $p_tags ) && ! is_wp_error( $p_tags ) ) {
			foreach ( $p_tags as $tg ) {
				$is_tmatch = in_array( (int) $tg->term_id, array_map( 'intval', $curr_tag_ids ), true );
				if ( $is_tmatch ) {
					$shared_tags++;
				}
				$tag_slugs[] = $tg->slug;
				$tag_list[]  = array(
					'slug'  => $tg->slug,
					'name'  => $tg->name,
					'match' => $is_tmatch,
				);
			}
			usort( $tag_list, function( $a, $b ) {
				return (int) $b['match'] - (int) $a['match'];
			} );
		}

		$same_author  = false;
		$author_names = array();
		if ( ! empty( $p_authors ) && ! is_wp_error( $p_authors ) ) {
			foreach ( $p_authors as $au ) {
				$author_names[] = $au->name;
				if ( in_array( (int) $au->term_id, array_map( 'intval', $curr_author_ids ), true ) ) {
					$same_author = true;
				}
			}
		}

		// Skor kecocokan dasar (Tag diprioritaskan paling kuat dibanding Genre umum)
		$tag_union     = count( array_unique( array_merge( $curr_tag_slugs, $tag_slugs ) ) );
		$tag_ratio_pts = ( $shared_tags > 0 && $tag_union > 0 ) ? ( ( $shared_tags / $tag_union ) * 22 ) : 0;
		$sim_score     = ( $shared_tags * 24 ) + $tag_ratio_pts + ( $shared_genres * 14 ) + ( $same_author ? 30 : 0 ) + ( $avg_rating * 2 );

		// Sinopsis ringkas bersih untuk Quick Preview
		$raw_excerpt = ! empty( $post_obj->post_excerpt ) ? $post_obj->post_excerpt : $post_obj->post_content;
		$clean_syn   = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $raw_excerpt ) ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $clean_syn ) > 340 ) {
			$clean_syn = rtrim( mb_substr( $clean_syn, 0, 340 ) ) . '…';
		} elseif ( strlen( $clean_syn ) > 340 ) {
			$clean_syn = rtrim( substr( $clean_syn, 0, 340 ) ) . '…';
		}

		$items[] = array(
			'id'            => $pid,
			'slug'          => $post_obj->post_name,
			'title'         => html_entity_decode( get_the_title( $pid ), ENT_QUOTES, 'UTF-8' ),
			'url'           => $novel_url,
			'cover'         => $cover_url,
			'status'        => $st_label,
			'statusKey'     => $st_key,
			'rating'        => round( $avg_rating, 1 ),
			'reviewCount'   => $review_count,
			'views'         => $views,
			'chapters'      => $total_ch,
			'firstChUrl'    => $first_ch_url,
			'firstChName'   => $first_ch_name,
			'genres'        => array_slice( $genre_list, 0, 5 ),
			'genreSlugs'    => $genre_slugs,
			'tags'          => array_slice( $tag_list, 0, 8 ),
			'tagSlugs'      => $tag_slugs,
			'sharedGenres'  => $shared_genres,
			'sharedTags'    => $shared_tags,
			'sameAuthor'    => $same_author,
			'author'        => ! empty( $author_names ) ? implode( ', ', $author_names ) : '',
			'simScore'      => round( $sim_score, 2 ),
			'synopsis'      => $clean_syn !== '' ? $clean_syn : 'Sinopsis belum tersedia. Buka halaman novel untuk melihat detail lengkap.',
		);
	}

	// Urutkan default berdasarkan skor kemiripan tertinggi dan simpan 24 terbaik untuk klien
	usort( $items, function( $a, $b ) {
		if ( $b['simScore'] !== $a['simScore'] ) {
			return ( $b['simScore'] > $a['simScore'] ) ? 1 : -1;
		}
		return $b['views'] - $a['views'];
	} );

// Simpan hingga 50 kandidat terbaik agar pencocokan perilaku pengguna di browser lebih akurat
	$final_pool = array_values( array_slice( $items, 0, 50 ) );
	$has_completed = count( array_filter( $final_pool, function( $it ) {
		return $it['statusKey'] === 'completed';
	} ) ) > 0;
	?>

	<section id="idn-smart-related" class="idn-srel" aria-label="Rekomendasi Serupa" hidden>
		<div class="idn-srel__head">
			<div class="idn-srel__title-wrap">
				<h2 class="idn-srel__title">Rekomendasi Serupa</h2>
				<p class="idn-srel__sub">Dipilih cerdas berdasarkan genre &amp; minat cerita ini</p>
			</div>

			<div class="idn-srel__actions">
				<button type="button" class="idn-srel__icon-btn" id="idn-srel-shuffle" title="Acak ulang rekomendasi" aria-label="Acak ulang rekomendasi">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>
					<span class="idn-srel__btn-lbl">Acak</span>
				</button>

				<button type="button" class="idn-srel__icon-btn" id="idn-srel-view-toggle" title="Ubah tampilan Grid / Geser" aria-label="Ubah tampilan Grid atau Geser">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
				</button>

				<a href="<?php echo esc_url( $explore_url ); ?>" class="idn-srel__more-btn">
					Jelajah <span aria-hidden="true">&rarr;</span>
				</a>
			</div>
		</div>

		<div class="idn-srel__tabs" role="tablist" aria-label="Filter Rekomendasi">
			<button type="button" class="idn-srel__tab is-active" data-tab="similar" role="tab" aria-selected="true">Cocok</button>
			<button type="button" class="idn-srel__tab" data-tab="rating" role="tab" aria-selected="false">Rating Tinggi</button>
			<button type="button" class="idn-srel__tab" data-tab="popular" role="tab" aria-selected="false">Populer</button>
			<button type="button" class="idn-srel__tab" data-tab="marathon" role="tab" aria-selected="false"><?php echo $has_completed ? 'Siap Maraton' : 'Bab Terbanyak'; ?></button>
			<button type="button" class="idn-srel__tab" data-tab="foryou" role="tab" aria-selected="false">Seleramu</button>
		</div>

		<div class="idn-srel__list" id="idn-srel-list"></div>

		<div class="idn-srel__foot" id="idn-srel-foot" hidden>
			<button type="button" class="idn-srel__loadmore" id="idn-srel-loadmore">Tampilkan Lainnya</button>
		</div>
	</section>

	<!-- Quick Preview Bottom Sheet (HP) / Modal (PC) -->
	<div id="idn-srel-modal" class="idn-srel-modal" role="dialog" aria-modal="true" aria-labelledby="idn-srel-modal-title" hidden>
		<div class="idn-srel-modal__backdrop" data-close-srel-modal></div>
		<div class="idn-srel-modal__sheet">
			<div class="idn-srel-modal__handle" aria-hidden="true"></div>
			<button type="button" class="idn-srel-modal__close" data-close-srel-modal aria-label="Tutup pratinjau">✕</button>
			<div class="idn-srel-modal__body" id="idn-srel-modal-body"></div>
		</div>
	</div>

	<script id="idn-smart-related-data" type="application/json"><?php echo wp_json_encode( array(
		'items'        => $final_pool,
		'hasCompleted' => $has_completed,
		'current'      => array(
			'id'         => $current_id,
			'slug'       => $curr_post ? $curr_post->post_name : '',
			'genreSlugs' => array_values( $curr_genre_slugs ),
			'tagSlugs'   => array_values( $curr_tag_slugs ),
		),
	) ); ?></script>
	<?php
}