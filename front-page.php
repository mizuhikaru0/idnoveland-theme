<?php
/**
 * Custom Front Page - Idnoveland (Full-Width App Style + Auto-Swipe Blur Spotlight)
 * Dilengkapi: Slider 5 Sorotan Auto-Swipe, Strip Lanjutkan Membaca, Top 10 Populer, Rilis Terbaru, Seri Baru, & Novel Tamat.
 */
get_header();

$paged    = max( 1, get_query_var( 'paged' ), get_query_var( 'page' ) );
$ajax_url = admin_url( 'admin-ajax.php' );
$now_ts   = current_time( 'timestamp' );

// Helper cek keberadaan tabel chapter sekali per request
if ( ! function_exists( 'idnoveland_has_chapters_table' ) ) {
	function idnoveland_has_chapters_table() {
		static $exists = null;
		if ( $exists !== null ) {
			return $exists;
		}
		global $wpdb;
		$table  = $wpdb->prefix . 'manga_chapters';
		$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );
		return $exists;
	}
}

// Filter pengurutan berdasarkan waktu rilis chapter terbaru (wp_manga_chapters)
if ( ! function_exists( 'idnoveland_sort_by_latest_chapter' ) ) {
	function idnoveland_sort_by_latest_chapter( $clauses, $query ) {
		global $wpdb;
		if ( idnoveland_has_chapters_table() ) {
			$table              = $wpdb->prefix . 'manga_chapters';
			$clauses['join']   .= " LEFT JOIN `{$table}` AS idn_ch ON ({$wpdb->posts}.ID = idn_ch.post_id) ";
			$clauses['groupby'] = "{$wpdb->posts}.ID";
			$clauses['orderby'] = " GREATEST(COALESCE(MAX(idn_ch.date), '1970-01-01 00:00:00'), {$wpdb->posts}.post_date) DESC ";
		}
		return $clauses;
	}
}

// Helper batch: ambil N chapter terbaru untuk banyak novel sekaligus dalam 1 query
if ( ! function_exists( 'idnoveland_get_batch_latest_chapters' ) ) {
	function idnoveland_get_batch_latest_chapters( $post_ids, $limit = 2 ) {
		global $wpdb;
		$grouped = array();
		$ids     = array_values( array_unique( array_filter( array_map( 'absint', (array) $post_ids ) ) ) );
		if ( empty( $ids ) || ! idnoveland_has_chapters_table() ) {
			return $grouped;
		}
		$table        = $wpdb->prefix . 'manga_chapters';
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, chapter_id, chapter_name, chapter_slug, date FROM `{$table}` WHERE post_id IN ({$placeholders})",
				...$ids
			)
		);
		if ( empty( $rows ) ) {
			return $grouped;
		}
		foreach ( $rows as $row ) {
			$pid = (int) $row->post_id;
			if ( ! isset( $grouped[ $pid ] ) ) {
				$grouped[ $pid ] = array();
			}
			$grouped[ $pid ][] = $row;
		}
		foreach ( $grouped as $pid => &$list ) {
			usort( $list, function( $a, $b ) {
				$cmp = strnatcasecmp( $b->chapter_name, $a->chapter_name );
				return $cmp !== 0 ? $cmp : strcmp( $b->date, $a->date );
			} );
			$list = array_slice( $list, 0, $limit );
		}
		unset( $list );
		return $grouped;
	}
}

// Fallback kompatibilitas jika ada modul lain yang memanggil per-novel
if ( ! function_exists( 'idnoveland_get_latest_chapters' ) ) {
	function idnoveland_get_latest_chapters( $post_id, $limit = 2 ) {
		$batch = idnoveland_get_batch_latest_chapters( array( $post_id ), $limit );
		return isset( $batch[ (int) $post_id ] ) ? $batch[ (int) $post_id ] : array();
	}
}

// Helper hitung total chapter untuk banyak novel sekaligus (1 query untuk Seri Baru)
if ( ! function_exists( 'idnoveland_get_batch_chapter_counts' ) ) {
	function idnoveland_get_batch_chapter_counts( $post_ids ) {
		global $wpdb;
		$counts = array();
		$ids    = array_values( array_unique( array_filter( array_map( 'absint', (array) $post_ids ) ) ) );
		if ( empty( $ids ) || ! idnoveland_has_chapters_table() ) {
			return $counts;
		}
		$table        = $wpdb->prefix . 'manga_chapters';
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, COUNT(chapter_id) AS total_ch FROM `{$table}` WHERE post_id IN ({$placeholders}) GROUP BY post_id",
				...$ids
			)
		);
		if ( ! empty( $rows ) ) {
			foreach ( $rows as $r ) {
				$counts[ (int) $r->post_id ] = (int) $r->total_ch;
			}
		}
		return $counts;
	}
}

// Helper ambil daftar Top 10 Trending (Mingguan -> Bulanan -> Total Views -> Terbaru)
if ( ! function_exists( 'idnoveland_get_trending_novels' ) ) {
	function idnoveland_get_trending_novels( $limit = 10 ) {
		$meta_keys = array(
			'_wp_manga_week_views_value',
			'_wp_manga_month_views_value',
			'_wp_manga_views',
		);
		foreach ( $meta_keys as $key ) {
			$q = new WP_Query( array(
				'post_type'      => 'wp-manga',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'meta_key'       => $key,
				'orderby'        => 'meta_value_num',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			) );
			if ( $q->have_posts() ) {
				return $q;
			}
		}
		return new WP_Query( array(
			'post_type'      => 'wp-manga',
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		) );
	}
}

add_filter( 'posts_clauses', 'idnoveland_sort_by_latest_chapter', 10, 2 );

// Query 1: 5 Novel Sorotan untuk Auto-Swipe Spotlight (hanya di halaman 1)
$hero_query = ( $paged === 1 ) ? new WP_Query( array(
	'post_type'      => 'wp-manga',
	'post_status'    => 'publish',
	'posts_per_page' => 5,
	'no_found_rows'  => true,
) ) : null;

// Query 2: Daftar Update Novel & Chapter Terbaru (Grid Full-Width)
$grid_query = new WP_Query( array(
	'post_type'      => 'wp-manga',
	'post_status'    => 'publish',
	'posts_per_page' => 15,
	'paged'          => $paged,
) );

remove_filter( 'posts_clauses', 'idnoveland_sort_by_latest_chapter', 10 );

// Query 3: Top 10 Trending (hanya di halaman 1)
$trending_query = ( $paged === 1 ) ? idnoveland_get_trending_novels( 10 ) : null;

// Query 4: Seri Baru Ditambahkan (murni urutan post_date DESC, permanen di halaman 1)
$new_series_query  = ( $paged === 1 ) ? new WP_Query( array(
	'post_type'      => 'wp-manga',
	'post_status'    => 'publish',
	'posts_per_page' => 12,
	'orderby'        => 'date',
	'order'          => 'DESC',
	'no_found_rows'  => true,
) ) : null;
$new_series_counts = ( $new_series_query && $new_series_query->have_posts() )
	? idnoveland_get_batch_chapter_counts( wp_list_pluck( $new_series_query->posts, 'ID' ) )
	: array();

// Query 5: Novel Tamat / Completed (hanya di halaman 1)
$completed_query = ( $paged === 1 ) ? new WP_Query( array(
	'post_type'      => 'wp-manga',
	'post_status'    => 'publish',
	'posts_per_page' => 10,
	'orderby'        => 'modified',
	'order'          => 'DESC',
	'no_found_rows'  => true,
	'meta_query'     => array(
		array(
			'key'     => '_wp_manga_status',
			'value'   => 'end',
			'compare' => '=',
		),
	),
) ) : null;

// Ambil seluruh chapter terbaru untuk Hero Sorotan, Rilis Terbaru, & Novel Tamat dalam 1 query batch
$batch_ids = array();
if ( $hero_query && $hero_query->have_posts() ) {
	$batch_ids = array_merge( $batch_ids, wp_list_pluck( $hero_query->posts, 'ID' ) );
}
if ( $grid_query->have_posts() ) {
	$batch_ids = array_merge( $batch_ids, wp_list_pluck( $grid_query->posts, 'ID' ) );
}
if ( $completed_query && $completed_query->have_posts() ) {
	$batch_ids = array_merge( $batch_ids, wp_list_pluck( $completed_query->posts, 'ID' ) );
}
$batch_latest_chapters = idnoveland_get_batch_latest_chapters( $batch_ids, 2 );

// Ambil daftar genre teratas untuk bar filter cepat
$genres = get_terms( array(
	'taxonomy'   => 'wp-manga-genre',
	'hide_empty' => true,
	'number'     => 12,
	'orderby'    => 'count',
	'order'      => 'DESC',
) );

$catalog_url = get_post_type_archive_link( 'wp-manga' ) ?: home_url( '/novel/' );
?>

<main id="idn-app-home" class="idn-home-wrap">
	<div class="idn-container">

		<?php if ( $paged === 1 && $hero_query && $hero_query->have_posts() ) :
			$hero_total = $hero_query->post_count;
		?>
		<!-- SLIDER SOROTAN AUTO-SWIPE (3–5 NOVEL) -->
		<section class="idn-hero-slider" id="idn-hero-slider" aria-label="Sorotan Novel">
			<div class="idn-hero-viewport">
				<div class="idn-hero-track" id="idn-hero-track">
					<?php $slide_idx = 0; while ( $hero_query->have_posts() ) : $hero_query->the_post();
						$hero_id      = get_the_ID();
						$hero_url     = get_permalink( $hero_id );
						$hero_cover   = get_the_post_thumbnail_url( $hero_id, 'medium_large' ) ?: get_the_post_thumbnail_url( $hero_id, 'full' );
						$hero_genres  = wp_get_post_terms( $hero_id, 'wp-manga-genre', array( 'number' => 3 ) );
						$hero_status  = get_post_meta( $hero_id, '_wp_manga_status', true );
						$status_text  = ( $hero_status === 'end' ) ? 'Tamat' : ( ( $hero_status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
						$status_class = ( $hero_status === 'end' ) ? 'is-completed' : ( ( $hero_status === 'on-hold' ) ? 'is-hiatus' : 'is-ongoing' );
						$excerpt      = wp_trim_words( wp_strip_all_tags( get_the_excerpt() ), 22, '...' );
						$hero_chs     = isset( $batch_latest_chapters[ $hero_id ] ) ? $batch_latest_chapters[ $hero_id ] : array();
						$latest_ch    = ! empty( $hero_chs ) ? $hero_chs[0] : null;
						$latest_url   = $latest_ch ? trailingslashit( $hero_url ) . $latest_ch->chapter_slug . '/' : $catalog_url;
						$latest_label = $latest_ch
							? preg_replace( '/^(?:chapter|bab)\s+/i', 'Ch. ', $latest_ch->chapter_name )
							: 'Katalog';
					?>
					<article class="idn-hero idn-hero-slide" data-slide="<?php echo esc_attr( $slide_idx ); ?>">
						<?php if ( $hero_cover ) : ?>
							<div class="idn-hero__backdrop" style="background-image: url('<?php echo esc_url( $hero_cover ); ?>');"></div>
						<?php endif; ?>
						<div class="idn-hero__inner">
							<a href="<?php echo esc_url( $hero_url ); ?>" class="idn-hero__cover">
								<?php if ( $hero_cover ) : ?>
									<img src="<?php echo esc_url( $hero_cover ); ?>" alt="<?php the_title_attribute(); ?>" <?php echo $slide_idx === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?> decoding="async">
								<?php endif; ?>
							</a>
							<div class="idn-hero__info">
								<div class="idn-hero__badges">
									<span class="idn-hero-status-pill <?php echo esc_attr( $status_class ); ?>">
										<span class="idn-hero-status-dot" aria-hidden="true"></span>
										<span>Sorotan</span>
										<span class="idn-hero-status-sep" aria-hidden="true">&middot;</span>
										<span class="idn-hero-status-val"><?php echo esc_html( $status_text ); ?></span>
									</span>
								</div>
								<?php if ( $slide_idx === 0 ) : ?>
									<h1 class="idn-hero__title">
										<a href="<?php echo esc_url( $hero_url ); ?>"><?php the_title(); ?></a>
									</h1>
								<?php else : ?>
									<h2 class="idn-hero__title">
										<a href="<?php echo esc_url( $hero_url ); ?>"><?php the_title(); ?></a>
									</h2>
								<?php endif; ?>
								<?php if ( ! empty( $hero_genres ) && ! is_wp_error( $hero_genres ) ) : ?>
									<div class="idn-hero__genres-inline">
										<?php foreach ( $hero_genres as $g_i => $g ) : ?>
											<?php if ( $g_i > 0 ) : ?><span class="idn-hero__gsep" aria-hidden="true">&middot;</span><?php endif; ?>
											<a href="<?php echo esc_url( get_term_link( $g ) ); ?>"><?php echo esc_html( $g->name ); ?></a>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
								<?php if ( $excerpt ) : ?>
									<p class="idn-hero__desc"><?php echo esc_html( $excerpt ); ?></p>
								<?php endif; ?>
								<div class="idn-hero__actions">
									<a href="<?php echo esc_url( $hero_url ); ?>" class="idn-btn-primary">Baca Sekarang</a>
									<a href="<?php echo esc_url( $latest_url ); ?>" class="idn-btn-ghost"><?php echo esc_html( $latest_label ); ?> &rarr;</a>
								</div>
							</div>
						</div>
					</article>
					<?php $slide_idx++; endwhile; wp_reset_postdata(); ?>
				</div>

				<?php if ( $hero_total > 1 ) : ?>
				<button type="button" class="idn-hero-nav idn-hero-nav--prev" id="idn-hero-prev" aria-label="Sorotan sebelumnya">&#8249;</button>
				<button type="button" class="idn-hero-nav idn-hero-nav--next" id="idn-hero-next" aria-label="Sorotan berikutnya">&#8250;</button>
				<?php endif; ?>
			</div>

			<?php if ( $hero_total > 1 ) : ?>
			<div class="idn-hero-dots" id="idn-hero-dots" role="tablist" aria-label="Navigasi Sorotan">
				<?php for ( $d = 0; $d < $hero_total; $d++ ) : ?>
					<button type="button" class="idn-hero-dot <?php echo $d === 0 ? 'is-active' : ''; ?>" data-dot="<?php echo esc_attr( $d ); ?>" aria-label="Sorotan <?php echo esc_attr( $d + 1 ); ?>" aria-selected="<?php echo $d === 0 ? 'true' : 'false'; ?>"></button>
				<?php endfor; ?>
			</div>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<?php if ( ! empty( $genres ) && ! is_wp_error( $genres ) ) : ?>
		<nav class="idn-genre-strip" aria-label="Filter Genre">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="idn-genre-chip is-active">Semua</a>
			<?php foreach ( $genres as $genre ) : ?>
				<a href="<?php echo esc_url( get_term_link( $genre ) ); ?>" class="idn-genre-chip">
					<?php echo esc_html( $genre->name ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php endif; ?>

		<?php if ( $paged === 1 ) : ?>
		<!-- BLOK DINAMIS 1: STRIP LANJUTKAN MEMBACA -->
		<section id="idn-continue-strip" class="idn-section idn-continue-section" hidden>
			<div class="idn-section__head">
				<h2 class="idn-section__title">Lanjutkan Membaca</h2>
				<a href="<?php echo esc_url( home_url( '/user-settings/' ) ); ?>" class="idn-section__all">Rak Buku &rarr;</a>
			</div>
			<div id="idn-continue-track" class="idn-continue-track"></div>
		</section>
		<?php endif; ?>

		<?php if ( $paged === 1 && $trending_query && $trending_query->have_posts() ) : ?>
		<!-- BLOK DINAMIS 2: TOP 10 POPULER -->
		<section class="idn-section idn-trending-section">
			<div class="idn-section__head">
				<h2 class="idn-section__title">Top 10 Populer</h2>
				<a href="<?php echo esc_url( add_query_arg( 'urut', 'popular', $catalog_url ) ); ?>" class="idn-section__all">Peringkat &rarr;</a>
			</div>

			<div class="idn-trending-track">
				<?php $rank = 1; while ( $trending_query->have_posts() ) : $trending_query->the_post();
					$t_id     = get_the_ID();
					$t_cover  = get_the_post_thumbnail_url( $t_id, 'medium_large' ) ?: get_the_post_thumbnail_url( $t_id, 'full' );
					$t_url    = get_permalink( $t_id );
					$t_genres = wp_get_post_terms( $t_id, 'wp-manga-genre', array( 'fields' => 'names', 'number' => 2 ) );
					$t_status = get_post_meta( $t_id, '_wp_manga_status', true );
					$t_badge  = ( $t_status === 'end' ) ? 'Tamat' : ( ( $t_status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
				?>
				<article class="idn-trend-card">
					<a href="<?php echo esc_url( $t_url ); ?>" class="idn-trend-card__thumb">
						<?php if ( $t_cover ) : ?>
							<img src="<?php echo esc_url( $t_cover ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy" decoding="async">
						<?php endif; ?>
						<span class="idn-trend-card__badge <?php echo $t_status === 'end' ? 'is-completed' : 'is-ongoing'; ?>">
							<?php echo esc_html( $t_badge ); ?>
						</span>
						<span class="idn-trend-card__rank" aria-hidden="true"><?php echo esc_html( $rank ); ?></span>
					</a>
					<div class="idn-trend-card__body">
						<h3 class="idn-trend-card__title">
							<a href="<?php echo esc_url( $t_url ); ?>" title="<?php the_title_attribute(); ?>">
								<?php the_title(); ?>
							</a>
						</h3>
						<?php if ( ! empty( $t_genres ) && ! is_wp_error( $t_genres ) ) : ?>
							<div class="idn-trend-card__genre"><?php echo esc_html( implode( ' • ', $t_genres ) ); ?></div>
						<?php endif; ?>
					</div>
				</article>
				<?php $rank++; endwhile; wp_reset_postdata(); ?>
			</div>
		</section>
		<?php endif; ?>

		<!-- RILIS TERBARU (GRID UTAMA) -->
		<section class="idn-section">
			<div class="idn-section__head">
				<h2 class="idn-section__title">Rilis Terbaru</h2>
				<a href="<?php echo esc_url( $catalog_url ); ?>" class="idn-section__all">Lihat Semua &rarr;</a>
			</div>

			<?php if ( $grid_query->have_posts() ) : ?>
				<div class="idn-novel-grid">
					<?php while ( $grid_query->have_posts() ) : $grid_query->the_post();
						$novel_id     = get_the_ID();
						$cover_url    = get_the_post_thumbnail_url( $novel_id, 'medium_large' ) ?: get_the_post_thumbnail_url( $novel_id, 'full' );
						$manga_status = get_post_meta( $novel_id, '_wp_manga_status', true );
						$badge_label  = ( $manga_status === 'end' ) ? 'Tamat' : ( ( $manga_status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
						$badge_class  = ( $manga_status === 'end' ) ? 'is-completed' : 'is-ongoing';
						$chapters     = isset( $batch_latest_chapters[ $novel_id ] ) ? $batch_latest_chapters[ $novel_id ] : array();
						$novel_url    = get_permalink( $novel_id );
					?>
					<article class="idn-card">
						<a href="<?php echo esc_url( $novel_url ); ?>" class="idn-card__thumb">
							<?php if ( $cover_url ) : ?>
								<img src="<?php echo esc_url( $cover_url ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy" decoding="async">
							<?php endif; ?>
							<span class="idn-card__badge <?php echo esc_attr( $badge_class ); ?>">
								<?php echo esc_html( $badge_label ); ?>
							</span>
						</a>

						<div class="idn-card__body">
							<h3 class="idn-card__title">
								<a href="<?php echo esc_url( $novel_url ); ?>" title="<?php the_title_attribute(); ?>">
									<?php the_title(); ?>
								</a>
							</h3>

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
					<?php endwhile; ?>
				</div>

				<?php if ( $grid_query->max_num_pages > 1 ) : ?>
				<div class="idn-pagination">
					<?php
					echo paginate_links( array(
						'total'     => $grid_query->max_num_pages,
						'current'   => $paged,
						'mid_size'  => 1,
						'prev_text' => '&lsaquo; Sebelumnya',
						'next_text' => 'Berikutnya &rsaquo;',
					) );
					?>
				</div>
				<?php endif; ?>

			<?php else : ?>
				<p class="idn-empty">Belum ada novel yang diterbitkan.</p>
			<?php endif; wp_reset_postdata(); ?>
		</section>

		<?php if ( $paged === 1 && $new_series_query && $new_series_query->have_posts() ) : ?>
		<!-- BLOK DINAMIS 3: SERI BARU -->
		<section class="idn-section idn-new-series-section">
			<div class="idn-section__head">
				<h2 class="idn-section__title">Seri Baru</h2>
				<a href="<?php echo esc_url( add_query_arg( 'urut', 'newest', $catalog_url ) ); ?>" class="idn-section__all">Lihat Semua &rarr;</a>
			</div>

			<div class="idn-new-track">
				<?php while ( $new_series_query->have_posts() ) : $new_series_query->the_post();
					$ns_id      = get_the_ID();
					$ns_cover   = get_the_post_thumbnail_url( $ns_id, 'medium_large' ) ?: get_the_post_thumbnail_url( $ns_id, 'full' );
					$ns_url     = get_permalink( $ns_id );
					$ns_type    = trim( (string) get_post_meta( $ns_id, '_wp_manga_type', true ) );
					$ns_status  = get_post_meta( $ns_id, '_wp_manga_status', true );
					$ns_genres  = wp_get_post_terms( $ns_id, 'wp-manga-genre', array( 'fields' => 'names', 'number' => 2 ) );
					$ns_ch_cnt  = isset( $new_series_counts[ $ns_id ] ) ? (int) $new_series_counts[ $ns_id ] : 0;
					$ns_added   = human_time_diff( get_post_time( 'U', false, $ns_id ), $now_ts );
					$ns_kicker  = $ns_type !== '' ? $ns_type : ( ! empty( $ns_genres ) && ! is_wp_error( $ns_genres ) ? $ns_genres[0] : 'Web Novel' );
					$ns_meta_ch = $ns_ch_cnt > 0 ? number_format_i18n( $ns_ch_cnt ) . ' Ch.' : 'Baru';
				?>
				<article class="idn-new-card">
					<a href="<?php echo esc_url( $ns_url ); ?>" class="idn-new-card__thumb">
						<?php if ( $ns_cover ) : ?>
							<img src="<?php echo esc_url( $ns_cover ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy" decoding="async">
						<?php endif; ?>
						<span class="idn-new-card__tag">
							<span class="idn-new-card__dot" aria-hidden="true"></span>BARU
						</span>
						<?php if ( $ns_status === 'end' ) : ?>
							<span class="idn-new-card__status is-completed">Tamat</span>
						<?php elseif ( $ns_status === 'on-hold' ) : ?>
							<span class="idn-new-card__status is-hiatus">Hiatus</span>
						<?php endif; ?>
						<div class="idn-new-card__overlay">
							<span class="idn-new-card__ch"><?php echo esc_html( $ns_meta_ch ); ?></span>
							<span class="idn-new-card__time"><?php echo esc_html( $ns_added ); ?></span>
						</div>
					</a>
					<div class="idn-new-card__body">
						<span class="idn-new-card__type"><?php echo esc_html( $ns_kicker ); ?></span>
						<h3 class="idn-new-card__title">
							<a href="<?php echo esc_url( $ns_url ); ?>" title="<?php the_title_attribute(); ?>">
								<?php the_title(); ?>
							</a>
						</h3>
						<?php if ( ! empty( $ns_genres ) && ! is_wp_error( $ns_genres ) ) : ?>
							<div class="idn-new-card__genre"><?php echo esc_html( implode( ' · ', $ns_genres ) ); ?></div>
						<?php endif; ?>
					</div>
				</article>
				<?php endwhile; wp_reset_postdata(); ?>
			</div>
		</section>
		<?php endif; ?>

		<?php if ( $paged === 1 && $completed_query && $completed_query->have_posts() ) : ?>
		<!-- BLOK DINAMIS 4: NOVEL TAMAT -->
		<section class="idn-section idn-completed-section">
			<div class="idn-section__head">
				<h2 class="idn-section__title">Novel Tamat</h2>
				<a href="<?php echo esc_url( add_query_arg( 'status[]', 'end', $catalog_url ) ); ?>" class="idn-section__all">Semua Tamat &rarr;</a>
			</div>

			<div class="idn-novel-grid">
				<?php while ( $completed_query->have_posts() ) : $completed_query->the_post();
					$c_id       = get_the_ID();
					$c_cover    = get_the_post_thumbnail_url( $c_id, 'medium_large' ) ?: get_the_post_thumbnail_url( $c_id, 'full' );
					$c_url      = get_permalink( $c_id );
					$c_chapters = isset( $batch_latest_chapters[ $c_id ] ) ? $batch_latest_chapters[ $c_id ] : array();
					$c_genres   = wp_get_post_terms( $c_id, 'wp-manga-genre', array( 'fields' => 'names', 'number' => 2 ) );
				?>
				<article class="idn-card">
					<a href="<?php echo esc_url( $c_url ); ?>" class="idn-card__thumb">
						<?php if ( $c_cover ) : ?>
							<img src="<?php echo esc_url( $c_cover ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy" decoding="async">
						<?php endif; ?>
						<span class="idn-card__badge is-completed">Tamat</span>
					</a>
					<div class="idn-card__body">
						<h3 class="idn-card__title">
							<a href="<?php echo esc_url( $c_url ); ?>" title="<?php the_title_attribute(); ?>">
								<?php the_title(); ?>
							</a>
						</h3>
						<div class="idn-card__chapters">
							<?php if ( ! empty( $c_chapters ) ) :
								$last_ch = $c_chapters[0];
							?>
								<a href="<?php echo esc_url( trailingslashit( $c_url ) . $last_ch->chapter_slug . '/' ); ?>" class="idn-ch-pill">
									<span class="idn-ch-pill__name"><?php echo esc_html( $last_ch->chapter_name ); ?></span>
								</a>
							<?php elseif ( ! empty( $c_genres ) && ! is_wp_error( $c_genres ) ) : ?>
								<span class="idn-ch-pill">
									<span class="idn-ch-pill__name"><?php echo esc_html( implode( ' • ', $c_genres ) ); ?></span>
								</span>
							<?php endif; ?>
						</div>
					</div>
				</article>
				<?php endwhile; wp_reset_postdata(); ?>
			</div>
		</section>
		<?php endif; ?>

	</div>
</main>

<?php if ( $paged === 1 ) : ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
	// 1. Auto-Swipe Slider Sorotan (3-5 Novel)
	const heroSlider = document.getElementById('idn-hero-slider');
	const heroTrack = document.getElementById('idn-hero-track');
	if (heroSlider && heroTrack) {
		const slides = Array.from(heroTrack.querySelectorAll('.idn-hero-slide'));
		const dots = Array.from(heroSlider.querySelectorAll('.idn-hero-dot'));
		const prevBtn = document.getElementById('idn-hero-prev');
		const nextBtn = document.getElementById('idn-hero-next');
		const total = slides.length;

		if (total > 1) {
			let current = 0;
			let autoTimer = null;
			let scrollSyncTimer = null;
			const INTERVAL_MS = 5000;

			const updateDots = (idx) => {
				dots.forEach((dot, i) => {
					const active = i === idx;
					dot.classList.toggle('is-active', active);
					dot.setAttribute('aria-selected', active ? 'true' : 'false');
				});
			};

			const goToSlide = (idx, smooth) => {
				current = ((idx % total) + total) % total;
				const leftPos = slides[current].offsetLeft;
				heroTrack.scrollTo({
					left: leftPos,
					behavior: smooth === false ? 'auto' : 'smooth'
				});
				updateDots(current);
			};

			const stopAuto = () => {
				if (autoTimer) {
					clearInterval(autoTimer);
					autoTimer = null;
				}
			};

			const startAuto = () => {
				stopAuto();
				if (document.hidden) return;
				autoTimer = setInterval(() => {
					goToSlide(current + 1, true);
				}, INTERVAL_MS);
			};

			if (prevBtn) {
				prevBtn.addEventListener('click', () => {
					goToSlide(current - 1, true);
					startAuto();
				});
			}

			if (nextBtn) {
				nextBtn.addEventListener('click', () => {
					goToSlide(current + 1, true);
					startAuto();
				});
			}

			dots.forEach((dot) => {
				dot.addEventListener('click', () => {
					const idx = parseInt(dot.dataset.dot, 10) || 0;
					goToSlide(idx, true);
					startAuto();
				});
			});

			// Sinkronkan indikator titik saat pengguna menggeser manual di HP
			heroTrack.addEventListener('scroll', () => {
				clearTimeout(scrollSyncTimer);
				scrollSyncTimer = setTimeout(() => {
					const w = heroTrack.clientWidth || 1;
					const idx = Math.round(heroTrack.scrollLeft / w);
					if (idx >= 0 && idx < total && idx !== current) {
						current = idx;
						updateDots(current);
					}
				}, 80);
			}, { passive: true });

			heroSlider.addEventListener('mouseenter', stopAuto);
			heroSlider.addEventListener('mouseleave', startAuto);
			heroTrack.addEventListener('touchstart', stopAuto, { passive: true });
			heroTrack.addEventListener('touchend', startAuto, { passive: true });

			document.addEventListener('visibilitychange', () => {
				if (document.hidden) stopAuto();
				else startAuto();
			});

			window.addEventListener('resize', () => {
				goToSlide(current, false);
			});

			startAuto();
		}
	}

	// 2. Strip Lanjutkan Membaca (localStorage + AJAX)
	const strip = document.getElementById('idn-continue-strip');
	const track = document.getElementById('idn-continue-track');
	if (!strip || !track) return;

	let progMap = {};
	let legacyPaths = [];
	try {
		progMap = JSON.parse(localStorage.getItem('idn_novel_progress_v1') || '{}');
		legacyPaths = JSON.parse(localStorage.getItem('idn_read_chapters') || '[]');
	} catch (e) {}

	legacyPaths.forEach((p, idx) => {
		const parts = p.replace(/^\/+|\/+$/g, '').split('/');
		if (parts.length >= 3 && (parts[0] === 'novel' || parts[0] === 'manga')) {
			const nSlug = parts[1];
			const cSlug = parts[parts.length - 1];
			if (!progMap[nSlug]) {
				progMap[nSlug] = {
					slug: nSlug,
					title: nSlug.replace(/-/g, ' ').replace(/\b\w/g, l => l.toUpperCase()),
					novelUrl: window.location.origin + '/' + parts[0] + '/' + nSlug + '/',
					cover: '',
					chapterTitle: cSlug.replace(/-/g, ' ').replace(/\b\w/g, l => l.toUpperCase()),
					chapterSlug: cSlug,
					chapterUrl: window.location.origin + p + '/',
					updatedAt: Date.now() - ((legacyPaths.length - idx) * 60000)
				};
			}
		}
	});

	const entries = Object.values(progMap)
		.sort((a, b) => (b.updatedAt || 0) - (a.updatedAt || 0))
		.slice(0, 8);

	if (!entries.length) return;

	const esc = (s) => String(s || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
	const shortCh = (name) => String(name || '').replace(/^(?:chapter|bab)\s+/i, 'Ch. ');

	const renderCards = (serverMeta) => {
		track.innerHTML = entries.map(item => {
			const srv = serverMeta[item.slug] || null;
			const title = srv ? srv.title : item.title;
			const cover = (srv && srv.cover) ? srv.cover : item.cover;
			const novelUrl = srv ? srv.url : item.novelUrl;

			let pct = 0;
			let nextLabel = 'Lanjut Baca';
			let nextUrl = item.chapterUrl;
			let subText = shortCh(item.chapterTitle);

			if (srv && Array.isArray(srv.chapters) && srv.chapters.length > 0) {
				const foundIdx = srv.chapters.findIndex(c => c.slug === item.chapterSlug);
				if (foundIdx !== -1) {
					pct = Math.min(100, Math.max(5, Math.round(((foundIdx + 1) / srv.total) * 100)));
					subText = shortCh(srv.chapters[foundIdx].name) + ' / ' + srv.total;
					if (foundIdx + 1 < srv.chapters.length) {
						nextLabel = 'Lanjut ' + shortCh(srv.chapters[foundIdx + 1].name);
						nextUrl = srv.chapters[foundIdx + 1].url;
					} else {
						nextLabel = 'Baca ' + shortCh(srv.chapters[foundIdx].name);
						nextUrl = srv.chapters[foundIdx].url;
					}
				}
			}

			return `
				<article class="idn-cont-card">
					<a href="${esc(novelUrl)}" class="idn-cont-card__cover">
						${cover ? `<img src="${esc(cover)}" alt="" loading="lazy" decoding="async">` : `<span>IDN</span>`}
					</a>
					<div class="idn-cont-card__body">
						<h3 class="idn-cont-card__title">
							<a href="${esc(novelUrl)}">${esc(title)}</a>
						</h3>
						<div class="idn-cont-card__sub">${esc(subText)}</div>
						${pct > 0 ? `<div class="idn-cont-card__bar"><span style="width:${pct}%"></span></div>` : ''}
						<a href="${esc(nextUrl)}" class="idn-cont-card__btn">${esc(nextLabel)} &rarr;</a>
					</div>
				</article>
			`;
		}).join('');
		strip.hidden = false;
	};

	renderCards({});

	const bodyParams = new URLSearchParams();
	bodyParams.append('action', 'idnoveland_bookshelf_progress');
	bodyParams.append('slugs', JSON.stringify(entries.map(e => e.slug)));

	fetch(<?php echo wp_json_encode( $ajax_url ); ?>, {
		method: 'POST',
		headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
		body: bodyParams.toString()
	})
	.then(r => r.json())
	.then(res => {
		if (res && res.success && res.data) {
			renderCards(res.data);
		}
	})
	.catch(() => {});
});
</script>
<?php endif; ?>

<?php get_footer(); ?>
