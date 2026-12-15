<?php
/**
 * Custom Katalog & Advanced Search Template - Idnoveland
 * Versi Efisien: Header padat tanpa subjudul generik, Batch Chapter Query (1 query),
 * & Leaderboard Khusus Mode Rating Tertinggi.
 */
get_header();

global $wpdb;

$paged       = max( 1, get_query_var( 'paged' ), get_query_var( 'page' ) );
$catalog_url = get_post_type_archive_link( 'wp-manga' ) ?: home_url( '/novel/' );
$now_ts      = current_time( 'timestamp' );

// Ambil parameter filter dari URL
$keyword = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ( is_search() ? get_search_query() : '' );
$sort    = isset( $_GET['urut'] ) ? sanitize_key( wp_unslash( $_GET['urut'] ) ) : '';
if ( empty( $sort ) && ! empty( $_GET['m_orderby'] ) ) {
	$m_order = sanitize_key( wp_unslash( $_GET['m_orderby'] ) );
	if ( in_array( $m_order, array( 'trending', 'views', 'popular' ), true ) ) {
		$sort = 'popular';
	} elseif ( in_array( $m_order, array( 'new-manga', 'newest', 'new' ), true ) ) {
		$sort = 'newest';
	} elseif ( $m_order === 'rating' ) {
		$sort = 'rating';
	} elseif ( $m_order === 'alphabet' ) {
		$sort = 'az';
	}
}
if ( empty( $sort ) ) {
	$sort = 'latest';
}
$is_ranking_view = ( $sort === 'popular' );
$is_newest_view  = ( $sort === 'newest' );
$is_rating_view  = ( $sort === 'rating' );

$status = isset( $_GET['status_novel'] ) ? sanitize_key( wp_unslash( $_GET['status_novel'] ) ) : '';
if ( $status === '' && ! empty( $_GET['status'] ) ) {
	$raw_st = is_array( $_GET['status'] ) ? reset( $_GET['status'] ) : $_GET['status'];
	$status = sanitize_key( wp_unslash( $raw_st ) );
}
$min_ch = isset( $_GET['min_ch'] ) ? absint( $_GET['min_ch'] ) : 0;
$n_type = isset( $_GET['tipe'] ) ? sanitize_text_field( wp_unslash( $_GET['tipe'] ) ) : '';
$rel_yr = isset( $_GET['rilis'] ) ? sanitize_text_field( wp_unslash( $_GET['rilis'] ) ) : '';

$inc_genres = isset( $_GET['g_in'] ) ? array_filter( array_map( 'sanitize_title', (array) $_GET['g_in'] ) ) : array();
$exc_genres = isset( $_GET['g_ex'] ) ? array_filter( array_map( 'sanitize_title', (array) $_GET['g_ex'] ) ) : array();

// Jika dibuka melalui halaman arsip taksonomi (/novel-genre/..., dll.)
$current_term    = is_tax() ? get_queried_object() : null;
$current_term_id = ( $current_term && ! is_wp_error( $current_term ) ) ? (int) $current_term->term_id : 0;
if ( $current_term && $current_term->taxonomy === 'wp-manga-genre' && ! in_array( $current_term->slug, $inc_genres, true ) ) {
	$inc_genres[] = $current_term->slug;
}

// Judul dinamis padat (subjudul hanya tampil jika taksonomi memiliki deskripsi khusus)
$archive_title    = 'Jelajah Novel';
$archive_subtitle = '';

if ( $current_term && ! is_wp_error( $current_term ) ) {
	$tax_labels       = array(
		'wp-manga-genre'   => 'Genre',
		'wp-manga-tag'     => 'Tag',
		'wp-manga-release' => 'Rilis',
	);
	$prefix           = isset( $tax_labels[ $current_term->taxonomy ] ) ? $tax_labels[ $current_term->taxonomy ] . ': ' : '';
	$archive_title    = $prefix . $current_term->name;
	$archive_subtitle = ! empty( $current_term->description ) ? trim( wp_strip_all_tags( $current_term->description ) ) : '';
} elseif ( $keyword !== '' ) {
	$archive_title = 'Cari: "' . $keyword . '"';
} elseif ( $is_ranking_view ) {
	$archive_title = 'Peringkat Populer';
} elseif ( $is_newest_view ) {
	$archive_title = 'Seri Baru';
} elseif ( $is_rating_view ) {
	$archive_title = 'Rating Tertinggi';
}

// Susun WP_Query
$args = array(
	'post_type'      => 'wp-manga',
	'post_status'    => 'publish',
	'posts_per_page' => 20,
	'paged'          => $paged,
);

$tax_query  = array( 'relation' => 'AND' );
$meta_query = array( 'relation' => 'AND' );

if ( $current_term && $current_term->taxonomy !== 'wp-manga-genre' ) {
	$tax_query[] = array(
		'taxonomy' => $current_term->taxonomy,
		'field'    => 'term_id',
		'terms'    => $current_term_id,
	);
}

foreach ( $inc_genres as $g_slug ) {
	$tax_query[] = array(
		'taxonomy' => 'wp-manga-genre',
		'field'    => 'slug',
		'terms'    => $g_slug,
	);
}

if ( ! empty( $exc_genres ) ) {
	$tax_query[] = array(
		'taxonomy' => 'wp-manga-genre',
		'field'    => 'slug',
		'terms'    => $exc_genres,
		'operator' => 'NOT IN',
	);
}

if ( $rel_yr !== '' ) {
	$tax_query[] = array(
		'taxonomy' => 'wp-manga-release',
		'field'    => 'slug',
		'terms'    => $rel_yr,
	);
}

if ( count( $tax_query ) > 1 ) {
	$args['tax_query'] = $tax_query;
}

if ( in_array( $status, array( 'on-going', 'end', 'on-hold' ), true ) ) {
	$meta_query[] = array(
		'key'     => '_wp_manga_status',
		'value'   => $status,
		'compare' => '=',
	);
}

if ( $n_type !== '' ) {
	$meta_query[] = array(
		'key'     => '_wp_manga_type',
		'value'   => $n_type,
		'compare' => '=',
	);
}

// Pencarian Judul Utama + Judul Alternatif
$post__in_constraints = null;
if ( $keyword !== '' ) {
	$like_kw = '%' . $wpdb->esc_like( $keyword ) . '%';
	$kw_ids  = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
			 LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_wp_manga_alternative')
			 WHERE p.post_type = 'wp-manga' AND p.post_status = 'publish'
			 AND (p.post_title LIKE %s OR pm.meta_value LIKE %s)",
			$like_kw,
			$like_kw
		)
	);
	$post__in_constraints = ! empty( $kw_ids ) ? array_map( 'intval', $kw_ids ) : array( 0 );
}

// Cek tabel chapter sekali
$ch_table = $wpdb->prefix . 'manga_chapters';
$has_tbl  = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ch_table ) ) === $ch_table );

// Filter Minimal Jumlah Chapter
if ( $min_ch > 0 && $has_tbl ) {
	$min_ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT post_id FROM `{$ch_table}` GROUP BY post_id HAVING COUNT(*) >= %d",
			$min_ch
		)
	);
	$min_ids = ! empty( $min_ids ) ? array_map( 'intval', $min_ids ) : array( 0 );
	if ( $post__in_constraints !== null ) {
		$intersect            = array_values( array_intersect( $post__in_constraints, $min_ids ) );
		$post__in_constraints = ! empty( $intersect ) ? $intersect : array( 0 );
	} else {
		$post__in_constraints = $min_ids;
	}
}

if ( $post__in_constraints !== null ) {
	$args['post__in'] = $post__in_constraints;
}

// Pengaturan Urutan
$custom_clauses_cb = null;
switch ( $sort ) {
	case 'newest':
		$args['orderby'] = 'date';
		$args['order']   = 'DESC';
		break;
	case 'popular':
		$args['meta_key'] = '_wp_manga_views';
		$args['orderby']  = 'meta_value_num';
		$args['order']    = 'DESC';
		break;
	case 'rating':
		$meta_query[] = array(
			'relation'        => 'OR',
			'idn_rating_has'  => array(
				'key'     => '_manga_avarage_reviews',
				'compare' => 'EXISTS',
				'type'    => 'DECIMAL(4,2)',
			),
			'idn_rating_none' => array(
				'key'     => '_manga_avarage_reviews',
				'compare' => 'NOT EXISTS',
			),
		);
		$args['orderby'] = array(
			'idn_rating_has' => 'DESC',
			'date'           => 'DESC',
		);
		break;
	case 'chapters':
		if ( $has_tbl ) {
			$custom_clauses_cb = function( $clauses ) use ( $wpdb, $ch_table ) {
				$clauses['join']   .= " LEFT JOIN `{$ch_table}` AS idn_cnt ON ({$wpdb->posts}.ID = idn_cnt.post_id) ";
				$clauses['groupby'] = "{$wpdb->posts}.ID";
				$clauses['orderby'] = " COUNT(idn_cnt.chapter_id) DESC, {$wpdb->posts}.post_date DESC ";
				return $clauses;
			};
		}
		break;
	case 'az':
		$args['orderby'] = 'title';
		$args['order']   = 'ASC';
		break;
	default:
		if ( $has_tbl ) {
			$custom_clauses_cb = function( $clauses ) use ( $wpdb, $ch_table ) {
				$clauses['join']   .= " LEFT JOIN `{$ch_table}` AS idn_lat ON ({$wpdb->posts}.ID = idn_lat.post_id) ";
				$clauses['groupby'] = "{$wpdb->posts}.ID";
				$clauses['orderby'] = " GREATEST(COALESCE(MAX(idn_lat.date), '1970-01-01 00:00:00'), {$wpdb->posts}.post_date) DESC ";
				return $clauses;
			};
		} else {
			$args['orderby'] = 'modified';
			$args['order']   = 'DESC';
		}
		break;
}

if ( count( $meta_query ) > 1 ) {
	$args['meta_query'] = $meta_query;
}

if ( $custom_clauses_cb ) {
	add_filter( 'posts_clauses', $custom_clauses_cb, 10 );
}

$catalog_query = new WP_Query( $args );

if ( $custom_clauses_cb ) {
	remove_filter( 'posts_clauses', $custom_clauses_cb, 10 );
}

// Ambil seluruh 2 chapter terbaru untuk hasil katalog dalam 1 query batch (tidak dipakai pada mode leaderboard rating)
$catalog_chapters_map = array();
if ( ! $is_rating_view && $has_tbl && $catalog_query->have_posts() ) {
	$cat_ids = array_values( array_unique( array_filter( array_map( 'absint', wp_list_pluck( $catalog_query->posts, 'ID' ) ) ) ) );
	if ( ! empty( $cat_ids ) ) {
		$placeholders = implode( ',', array_fill( 0, count( $cat_ids ), '%d' ) );
		$ch_rows      = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, chapter_id, chapter_name, chapter_slug, date FROM `{$ch_table}` WHERE post_id IN ({$placeholders})",
				...$cat_ids
			)
		);
		if ( ! empty( $ch_rows ) ) {
			foreach ( $ch_rows as $r ) {
				$pid = (int) $r->post_id;
				if ( ! isset( $catalog_chapters_map[ $pid ] ) ) {
					$catalog_chapters_map[ $pid ] = array();
				}
				$catalog_chapters_map[ $pid ][] = $r;
			}
			foreach ( $catalog_chapters_map as &$ch_list ) {
				usort( $ch_list, function( $a, $b ) {
					$cmp = strnatcasecmp( $b->chapter_name, $a->chapter_name );
					return $cmp !== 0 ? $cmp : strcmp( $b->date, $a->date );
				} );
				$ch_list = array_slice( $ch_list, 0, 2 );
			}
			unset( $ch_list );
		}
	}
}

// Data pendukung untuk panel Advanced Search
$all_genres = get_terms( array(
	'taxonomy'   => 'wp-manga-genre',
	'hide_empty' => true,
	'orderby'    => 'name',
	'order'      => 'ASC',
) );

$release_years = get_terms( array(
	'taxonomy'   => 'wp-manga-release',
	'hide_empty' => true,
	'orderby'    => 'name',
	'order'      => 'DESC',
) );

$available_types = get_transient( 'idn_catalog_types_v1' );
if ( false === $available_types ) {
	$available_types = $wpdb->get_col(
		"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_manga_type' AND meta_value != '' ORDER BY meta_value ASC"
	);
	$available_types = is_array( $available_types ) ? $available_types : array();
	set_transient( 'idn_catalog_types_v1', $available_types, HOUR_IN_SECONDS );
}

$active_filter_count = count( $inc_genres ) + count( $exc_genres )
	+ ( $status !== '' ? 1 : 0 )
	+ ( $min_ch > 0 ? 1 : 0 )
	+ ( $n_type !== '' ? 1 : 0 )
	+ ( $rel_yr !== '' ? 1 : 0 );

$has_advanced_open = ( $active_filter_count > 0 );
?>

<main id="idn-app-catalog" class="idn-home-wrap">
	<div class="idn-container">

		<header class="idn-catalog-head <?php echo $archive_subtitle === '' ? 'is-compact' : ''; ?>">
			<div class="idn-catalog-head__info">
				<span class="idn-catalog-count"><?php echo number_format_i18n( $catalog_query->found_posts ); ?> Novel</span>
				<h1 class="idn-catalog-title"><?php echo esc_html( $archive_title ); ?></h1>
				<?php if ( $archive_subtitle !== '' ) : ?>
					<p class="idn-catalog-desc"><?php echo esc_html( $archive_subtitle ); ?></p>
				<?php endif; ?>
			</div>
		</header>

		<!-- PANEL PENCARIAN & ADVANCED SEARCH -->
		<section class="idn-adv-box" aria-label="Pencarian dan Filter Lanjutan">
			<form method="get" action="<?php echo esc_url( $catalog_url ); ?>" id="idn-adv-form">
				<div class="idn-adv-top">
					<div class="idn-adv-search-wrap">
						<svg class="idn-adv-search-ico" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
						<input type="search" name="q" id="idn-adv-q" value="<?php echo esc_attr( $keyword ); ?>" placeholder="Cari judul atau judul alternatif..." autocomplete="off">
						<?php if ( $keyword !== '' ) : ?>
							<button type="button" id="idn-adv-clear-q" class="idn-adv-clear-q" aria-label="Hapus kata kunci">✕</button>
						<?php endif; ?>
					</div>

					<div class="idn-adv-top-controls">
						<select name="urut" id="idn-sort-select" class="idn-adv-select" aria-label="Urutkan hasil">
							<option value="latest" <?php selected( $sort, 'latest' ); ?>>Update Terbaru</option>
							<option value="newest" <?php selected( $sort, 'newest' ); ?>>Seri Baru</option>
							<option value="popular" <?php selected( $sort, 'popular' ); ?>>Paling Populer</option>
							<option value="rating" <?php selected( $sort, 'rating' ); ?>>Rating Tertinggi</option>
							<option value="chapters" <?php selected( $sort, 'chapters' ); ?>>Chapter Terbanyak</option>
							<option value="az" <?php selected( $sort, 'az' ); ?>>Judul A – Z</option>
						</select>

						<button type="button" id="idn-toggle-adv-drawer" class="idn-adv-toggle-btn <?php echo $has_advanced_open ? 'is-open' : ''; ?>" aria-expanded="<?php echo $has_advanced_open ? 'true' : 'false'; ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
							<span>Filter</span>
							<?php if ( $active_filter_count > 0 ) : ?>
								<span class="idn-adv-badge"><?php echo esc_html( $active_filter_count ); ?></span>
							<?php endif; ?>
						</button>

						<button type="submit" class="idn-adv-submit-btn">Cari</button>
					</div>
				</div>

				<!-- LACI ADVANCED SEARCH -->
				<div id="idn-adv-drawer" class="idn-adv-drawer" <?php echo $has_advanced_open ? '' : 'hidden'; ?>>
					<div class="idn-adv-grid">
						<!-- Kolom 1: Status -->
						<div class="idn-adv-field">
							<label class="idn-adv-label">Status</label>
							<div class="idn-adv-pills" data-radio-group="status_novel">
								<input type="hidden" name="status_novel" id="idn-input-status" value="<?php echo esc_attr( $status ); ?>">
								<button type="button" class="idn-adv-pill <?php echo $status === '' ? 'is-active' : ''; ?>" data-val="">Semua</button>
								<button type="button" class="idn-adv-pill <?php echo $status === 'on-going' ? 'is-active' : ''; ?>" data-val="on-going">OnGoing</button>
								<button type="button" class="idn-adv-pill <?php echo $status === 'end' ? 'is-active' : ''; ?>" data-val="end">Tamat</button>
								<button type="button" class="idn-adv-pill <?php echo $status === 'on-hold' ? 'is-active' : ''; ?>" data-val="on-hold">Hiatus</button>
							</div>
						</div>

						<!-- Kolom 2: Minimal Chapter -->
						<div class="idn-adv-field">
							<label class="idn-adv-label">Minimal Chapter</label>
							<div class="idn-adv-pills" data-radio-group="min_ch">
								<input type="hidden" name="min_ch" id="idn-input-minch" value="<?php echo esc_attr( $min_ch ); ?>">
								<button type="button" class="idn-adv-pill <?php echo $min_ch === 0 ? 'is-active' : ''; ?>" data-val="0">Bebas</button>
								<button type="button" class="idn-adv-pill <?php echo $min_ch === 20 ? 'is-active' : ''; ?>" data-val="20">&ge; 20</button>
								<button type="button" class="idn-adv-pill <?php echo $min_ch === 50 ? 'is-active' : ''; ?>" data-val="50">&ge; 50</button>
								<button type="button" class="idn-adv-pill <?php echo $min_ch === 100 ? 'is-active' : ''; ?>" data-val="100">&ge; 100</button>
								<button type="button" class="idn-adv-pill <?php echo $min_ch === 300 ? 'is-active' : ''; ?>" data-val="300">&ge; 300</button>
							</div>
						</div>

						<!-- Kolom 3: Tipe & Tahun Rilis -->
						<div class="idn-adv-field idn-adv-field--dual">
							<?php if ( ! empty( $available_types ) ) : ?>
							<div>
								<label for="idn-select-tipe" class="idn-adv-label">Tipe</label>
								<select name="tipe" id="idn-select-tipe" class="idn-adv-subselect">
									<option value="">Semua Tipe</option>
									<?php foreach ( $available_types as $tp ) : ?>
										<option value="<?php echo esc_attr( $tp ); ?>" <?php selected( $n_type, $tp ); ?>><?php echo esc_html( $tp ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<?php endif; ?>

							<?php if ( ! empty( $release_years ) && ! is_wp_error( $release_years ) ) : ?>
							<div>
								<label for="idn-select-rilis" class="idn-adv-label">Tahun Rilis</label>
								<select name="rilis" id="idn-select-rilis" class="idn-adv-subselect">
									<option value="">Semua Tahun</option>
									<?php foreach ( $release_years as $yr ) : ?>
										<option value="<?php echo esc_attr( $yr->slug ); ?>" <?php selected( $rel_yr, $yr->slug ); ?>><?php echo esc_html( $yr->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<?php endif; ?>
						</div>
					</div>

					<!-- Multi-Genre 3-Status -->
					<?php if ( ! empty( $all_genres ) && ! is_wp_error( $all_genres ) ) : ?>
					<div class="idn-adv-genre-section">
						<div class="idn-adv-genre-head">
							<span class="idn-adv-label">Genre <small>(1x <strong>+Sertakan</strong> &middot; 2x <strong>&minus;Kecualikan</strong>)</small></span>
							<input type="text" id="idn-genre-quick-filter" class="idn-genre-quick-input" placeholder="Cari genre..." autocomplete="off">
						</div>

						<div class="idn-adv-genre-pool" id="idn-adv-genre-pool">
							<?php foreach ( $all_genres as $g ) :
								$state = 'neutral';
								if ( in_array( $g->slug, $inc_genres, true ) ) {
									$state = 'include';
								} elseif ( in_array( $g->slug, $exc_genres, true ) ) {
									$state = 'exclude';
								}
								$g_lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $g->name ) : strtolower( $g->name );
							?>
								<button type="button"
									class="idn-tri-genre is-<?php echo esc_attr( $state ); ?>"
									data-slug="<?php echo esc_attr( $g->slug ); ?>"
									data-name="<?php echo esc_attr( $g_lower ); ?>"
									data-state="<?php echo esc_attr( $state ); ?>">
									<span class="idn-tri-genre__mark"><?php echo $state === 'include' ? '+' : ( $state === 'exclude' ? '−' : '' ); ?></span>
									<span><?php echo esc_html( $g->name ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
						<div id="idn-hidden-genre-inputs"></div>
					</div>
					<?php endif; ?>

					<!-- Preset Tersimpan & Tombol Aksi -->
					<div class="idn-adv-footer">
						<div class="idn-adv-presets">
							<button type="button" id="idn-save-preset-btn" class="idn-adv-preset-save">+ Simpan Preset</button>
							<div id="idn-preset-list" class="idn-adv-preset-list"></div>
						</div>

						<div class="idn-adv-footer-actions">
							<a href="<?php echo esc_url( $catalog_url ); ?>" class="idn-adv-reset-btn">Reset</a>
							<button type="submit" class="idn-adv-apply-btn">Terapkan</button>
						</div>
					</div>
				</div>
			</form>

			<!-- Ringkasan Filter Aktif -->
			<?php if ( $keyword !== '' || $has_advanced_open ) : ?>
			<div class="idn-active-filters" id="idn-active-filters">
				<span class="idn-active-filters__label">Aktif:</span>
				<?php if ( $keyword !== '' ) : ?>
					<span class="idn-af-chip">"<?php echo esc_html( $keyword ); ?>" <button type="button" data-clear-field="q">✕</button></span>
				<?php endif; ?>
				<?php if ( $status !== '' ) : ?>
					<span class="idn-af-chip"><?php echo esc_html( $status === 'end' ? 'Tamat' : ( $status === 'on-hold' ? 'Hiatus' : 'OnGoing' ) ); ?> <button type="button" data-clear-field="status_novel">✕</button></span>
				<?php endif; ?>
				<?php if ( $min_ch > 0 ) : ?>
					<span class="idn-af-chip">&ge; <?php echo esc_html( $min_ch ); ?> Ch. <button type="button" data-clear-field="min_ch">✕</button></span>
				<?php endif; ?>
				<?php if ( $n_type !== '' ) : ?>
					<span class="idn-af-chip"><?php echo esc_html( $n_type ); ?> <button type="button" data-clear-field="tipe">✕</button></span>
				<?php endif; ?>
				<?php if ( $rel_yr !== '' ) : ?>
					<span class="idn-af-chip"><?php echo esc_html( $rel_yr ); ?> <button type="button" data-clear-field="rilis">✕</button></span>
				<?php endif; ?>
				<?php foreach ( $inc_genres as $ig ) : ?>
					<span class="idn-af-chip is-inc">+ <?php echo esc_html( ucwords( str_replace( '-', ' ', $ig ) ) ); ?> <button type="button" data-clear-genre="<?php echo esc_attr( $ig ); ?>">✕</button></span>
				<?php endforeach; ?>
				<?php foreach ( $exc_genres as $eg ) : ?>
					<span class="idn-af-chip is-exc">− <?php echo esc_html( ucwords( str_replace( '-', ' ', $eg ) ) ); ?> <button type="button" data-clear-genre="<?php echo esc_attr( $eg ); ?>">✕</button></span>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
		</section>

		<!-- HASIL KATALOG -->
		<?php if ( $catalog_query->have_posts() ) : ?>
			<?php
			$per_page_rank = (int) $catalog_query->get( 'posts_per_page' );
			if ( $per_page_rank <= 0 ) {
				$per_page_rank = 20;
			}
			$rank_num = ( ( max( 1, (int) $paged ) - 1 ) * $per_page_rank ) + 1;
			?>

			<?php if ( $is_rating_view ) : ?>
				<!-- TAMPILAN KHUSUS LEADERBOARD RATING TERTINGGI (BERSIH & RAMAH MATA) -->
				<div class="idn-rating-board">
					<?php
					while ( $catalog_query->have_posts() ) : $catalog_query->the_post();
						$novel_id     = get_the_ID();
						$novel_url    = get_permalink( $novel_id );
						$cover_url    = get_the_post_thumbnail_url( $novel_id, 'medium' ) ?: get_the_post_thumbnail_url( $novel_id, 'full' );
						$avg_rating   = (float) get_post_meta( $novel_id, '_manga_avarage_reviews', true );
						$reviews_raw  = get_post_meta( $novel_id, '_manga_reviews', true );
						$review_count = is_array( $reviews_raw ) ? count( $reviews_raw ) : 0;
						$rating_pct   = min( 100, max( 0, ( $avg_rating / 5 ) * 100 ) );
						$rank_class   = ( $rank_num <= 3 ) ? 'is-top-' . $rank_num : '';

						$manga_status = get_post_meta( $novel_id, '_wp_manga_status', true );
						$status_label = ( $manga_status === 'end' ) ? 'Tamat' : ( ( $manga_status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
						$dot_class    = ( $manga_status === 'end' ) ? 'is-completed' : ( ( $manga_status === 'on-hold' ) ? 'is-hiatus' : '' );

						$genres      = get_the_terms( $novel_id, 'wp-manga-genre' );
						$genre_names = array();
						if ( ! empty( $genres ) && ! is_wp_error( $genres ) ) {
							foreach ( array_slice( $genres, 0, 2 ) as $g ) {
								$genre_names[] = $g->name;
							}
						}
					?>
					<a href="<?php echo esc_url( $novel_url ); ?>" class="idn-rating-card">
						<span class="idn-rating-card__rank <?php echo esc_attr( $rank_class ); ?>">#<?php echo esc_html( $rank_num ); ?></span>

						<div class="idn-rating-card__thumb">
							<?php if ( $cover_url ) : ?>
								<img src="<?php echo esc_url( $cover_url ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy" decoding="async">
							<?php endif; ?>
						</div>

						<div class="idn-rating-card__info">
							<h3 class="idn-rating-card__title"><?php the_title(); ?></h3>
							<div class="idn-rating-card__meta">
								<span class="idn-rating-dot <?php echo esc_attr( $dot_class ); ?>" aria-hidden="true"></span>
								<span><?php echo esc_html( $status_label ); ?></span>
								<?php if ( ! empty( $genre_names ) ) : ?>
									<span>&middot;</span>
									<span><?php echo esc_html( implode( ', ', $genre_names ) ); ?></span>
								<?php endif; ?>
							</div>
							<?php if ( $avg_rating > 0 ) : ?>
								<div class="idn-rating-bar" aria-hidden="true">
									<span class="idn-rating-bar__fill" style="width: <?php echo esc_attr( $rating_pct ); ?>%;"></span>
								</div>
							<?php endif; ?>
						</div>

						<div class="idn-rating-card__scorebox <?php echo $avg_rating <= 0 ? 'is-unrated' : ''; ?>">
							<?php if ( $avg_rating > 0 ) : ?>
								<span class="idn-rating-card__score">
									<span class="idn-star" aria-hidden="true">★</span><?php echo esc_html( number_format( $avg_rating, 1 ) ); ?>
								</span>
								<span class="idn-rating-card__votes"><?php echo esc_html( number_format_i18n( $review_count ) ); ?> ulasan</span>
							<?php else : ?>
								<span class="idn-rating-card__score">—</span>
								<span class="idn-rating-card__votes">Belum dinilai</span>
							<?php endif; ?>
						</div>
					</a>
					<?php
						$rank_num++;
					endwhile;
					?>
				</div>

			<?php else : ?>
				<!-- TAMPILAN GRID STANDAR (UPDATE TERBARU, POPULER, SERI BARU, DLL.) -->
				<div class="idn-novel-grid">
					<?php
					while ( $catalog_query->have_posts() ) : $catalog_query->the_post();
						$novel_id     = get_the_ID();
						$cover_url    = get_the_post_thumbnail_url( $novel_id, 'medium_large' ) ?: get_the_post_thumbnail_url( $novel_id, 'full' );
						$manga_status = get_post_meta( $novel_id, '_wp_manga_status', true );
						$badge_label  = ( $manga_status === 'end' ) ? 'Tamat' : ( ( $manga_status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
						$badge_class  = ( $manga_status === 'end' ) ? 'is-completed' : 'is-ongoing';
						$chapters     = isset( $catalog_chapters_map[ $novel_id ] ) ? $catalog_chapters_map[ $novel_id ] : array();
						$novel_url    = get_permalink( $novel_id );
						$added_diff   = $is_newest_view ? human_time_diff( get_post_time( 'U', false, $novel_id ), $now_ts ) : '';
					?>
					<article class="idn-card">
						<a href="<?php echo esc_url( $novel_url ); ?>" class="idn-card__thumb">
							<?php if ( $cover_url ) : ?>
								<img src="<?php echo esc_url( $cover_url ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy" decoding="async">
							<?php endif; ?>
							<span class="idn-card__badge <?php echo esc_attr( $badge_class ); ?>">
								<?php echo esc_html( $badge_label ); ?>
							</span>
							<?php if ( ! empty( $is_ranking_view ) ) :
								$rank_tier = ( $rank_num <= 3 ) ? 'is-top-' . $rank_num : 'is-normal';
							?>
								<span class="idn-card__rank <?php echo esc_attr( $rank_tier ); ?>">#<?php echo esc_html( $rank_num ); ?></span>
							<?php elseif ( ! empty( $is_newest_view ) ) : ?>
								<span class="idn-card__new-tag"><span class="idn-new-card__dot" aria-hidden="true"></span>BARU</span>
							<?php endif; ?>
						</a>

						<div class="idn-card__body">
							<div>
								<h3 class="idn-card__title">
									<a href="<?php echo esc_url( $novel_url ); ?>" title="<?php the_title_attribute(); ?>">
										<?php the_title(); ?>
									</a>
								</h3>
								<?php if ( $is_newest_view && $added_diff !== '' ) : ?>
									<div class="idn-card__added"><?php echo esc_html( $added_diff ); ?> lalu</div>
								<?php endif; ?>
							</div>

							<div class="idn-card__chapters">
								<?php if ( ! empty( $chapters ) ) : ?>
									<?php foreach ( $chapters as $ch ) :
										$ch_url    = trailingslashit( $novel_url ) . $ch->chapter_slug . '/';
										$time_diff = human_time_diff( strtotime( $ch->date ), $now_ts );
									?>
									<a href="<?php echo esc_url( $ch_url ); ?>" class="idn-ch-pill">
										<span class="idn-ch-pill__name"><?php echo esc_html( $ch->chapter_name ); ?></span>
										<span class="idn-ch-pill__time"><?php echo esc_html( $time_diff ); ?></span>
									</a>
									<?php endforeach; ?>
								<?php else : ?>
									<a href="<?php echo esc_url( $novel_url ); ?>" class="idn-ch-pill">
										<span class="idn-ch-pill__name">Lihat Detail</span>
									</a>
								<?php endif; ?>
							</div>
						</div>
					</article>
					<?php
						$rank_num++;
					endwhile;
					?>
				</div>
			<?php endif; ?>

			<?php if ( $catalog_query->max_num_pages > 1 ) : ?>
			<div class="idn-pagination">
				<?php
				echo paginate_links( array(
					'total'     => $catalog_query->max_num_pages,
					'current'   => $paged,
					'mid_size'  => 1,
					'prev_text' => '&lsaquo; Sebelumnya',
					'next_text' => 'Berikutnya &rsaquo;',
				) );
				?>
			</div>
			<?php endif; ?>

		<?php else : ?>
			<div class="idn-empty-box">
				<p>Tidak ada novel yang cocok dengan filter ini.</p>
				<a href="<?php echo esc_url( $catalog_url ); ?>" class="idn-btn-primary">Reset Filter</a>
			</div>
		<?php endif; wp_reset_postdata(); ?>

	</div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
	const form = document.getElementById('idn-adv-form');
	const drawer = document.getElementById('idn-adv-drawer');
	const toggleBtn = document.getElementById('idn-toggle-adv-drawer');
	const sortSelect = document.getElementById('idn-sort-select');
	const qInput = document.getElementById('idn-adv-q');
	const clearQBtn = document.getElementById('idn-adv-clear-q');
	const hiddenGenreBox = document.getElementById('idn-hidden-genre-inputs');
	const genreBtns = Array.from(document.querySelectorAll('.idn-tri-genre'));
	const genreQuickInput = document.getElementById('idn-genre-quick-filter');

	if (!form) return;

	if (toggleBtn && drawer) {
		toggleBtn.addEventListener('click', function() {
			const isHidden = drawer.hidden;
			drawer.hidden = !isHidden;
			toggleBtn.classList.toggle('is-open', isHidden);
			toggleBtn.setAttribute('aria-expanded', String(isHidden));
		});
	}

	if (sortSelect) {
		sortSelect.addEventListener('change', () => form.submit());
	}

	if (clearQBtn && qInput) {
		clearQBtn.addEventListener('click', function() {
			qInput.value = '';
			form.submit();
		});
	}

	document.querySelectorAll('[data-radio-group]').forEach(group => {
		const hiddenInput = group.querySelector('input[type="hidden"]');
		const pills = group.querySelectorAll('.idn-adv-pill');
		pills.forEach(pill => {
			pill.addEventListener('click', function() {
				pills.forEach(p => p.classList.remove('is-active'));
				pill.classList.add('is-active');
				if (hiddenInput) hiddenInput.value = pill.dataset.val;
			});
		});
	});

	function syncGenreInputs() {
		if (!hiddenGenreBox) return;
		hiddenGenreBox.innerHTML = '';
		genreBtns.forEach(btn => {
			const state = btn.dataset.state;
			const slug = btn.dataset.slug;
			if (state === 'include' || state === 'exclude') {
				const inp = document.createElement('input');
				inp.type = 'hidden';
				inp.name = state === 'include' ? 'g_in[]' : 'g_ex[]';
				inp.value = slug;
				hiddenGenreBox.appendChild(inp);
			}
		});
	}

	genreBtns.forEach(btn => {
		btn.addEventListener('click', function() {
			const curr = btn.dataset.state;
			const next = curr === 'neutral' ? 'include' : (curr === 'include' ? 'exclude' : 'neutral');
			btn.dataset.state = next;
			btn.classList.remove('is-neutral', 'is-include', 'is-exclude');
			btn.classList.add('is-' + next);
			const mark = btn.querySelector('.idn-tri-genre__mark');
			if (mark) mark.textContent = next === 'include' ? '+' : (next === 'exclude' ? '−' : '');
			syncGenreInputs();
		});
	});
	syncGenreInputs();

	if (genreQuickInput) {
		genreQuickInput.addEventListener('input', function() {
			const kw = this.value.trim().toLowerCase();
			genreBtns.forEach(btn => {
				btn.style.display = (btn.dataset.name || '').includes(kw) ? '' : 'none';
			});
		});
	}

	document.querySelectorAll('[data-clear-field]').forEach(btn => {
		btn.addEventListener('click', function() {
			const fieldName = btn.dataset.clearField;
			const el = form.querySelector('[name="' + fieldName + '"]');
			if (el) {
				el.value = fieldName === 'min_ch' ? '0' : '';
				form.submit();
			}
		});
	});

	document.querySelectorAll('[data-clear-genre]').forEach(btn => {
		btn.addEventListener('click', function() {
			const slug = btn.dataset.clearGenre;
			const targetBtn = genreBtns.find(b => b.dataset.slug === slug);
			if (targetBtn) {
				targetBtn.dataset.state = 'neutral';
				syncGenreInputs();
				form.submit();
			}
		});
	});

	const PRESET_KEY = 'idn_catalog_presets_v1';
	const savePresetBtn = document.getElementById('idn-save-preset-btn');
	const presetListEl = document.getElementById('idn-preset-list');

	const loadPresets = () => {
		try { return JSON.parse(localStorage.getItem(PRESET_KEY) || '[]'); } catch (e) { return []; }
	};
	const savePresets = (list) => {
		try { localStorage.setItem(PRESET_KEY, JSON.stringify(list)); } catch (e) {}
	};

	function renderPresets() {
		if (!presetListEl) return;
		const list = loadPresets();
		presetListEl.innerHTML = '';
		list.forEach((p, idx) => {
			const wrap = document.createElement('span');
			wrap.className = 'idn-preset-chip';

			const link = document.createElement('a');
			link.href = p.url;
			link.textContent = p.name;

			const del = document.createElement('button');
			del.type = 'button';
			del.textContent = '✕';
			del.title = 'Hapus preset';
			del.addEventListener('click', () => {
				const updated = loadPresets().filter((_, i) => i !== idx);
				savePresets(updated);
				renderPresets();
			});

			wrap.appendChild(link);
			wrap.appendChild(del);
			presetListEl.appendChild(wrap);
		});
	}

	if (savePresetBtn) {
		savePresetBtn.addEventListener('click', function() {
			const name = prompt('Nama preset filter (mis. Tamat + Fantasi):');
			if (!name || !name.trim()) return;
			const params = new URLSearchParams(new FormData(form));
			const targetUrl = form.action + '?' + params.toString();
			const list = loadPresets();
			list.unshift({ name: name.trim().slice(0, 28), url: targetUrl });
			savePresets(list.slice(0, 6));
			renderPresets();
		});
	}

	renderPresets();
});
</script>

<?php get_footer(); ?>
