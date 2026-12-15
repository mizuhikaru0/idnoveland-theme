<?php
/**
 * Custom 404 Not Found Template - Idnoveland
 * Desain bersih ala aplikasi baca + pencarian cepat + 4 rekomendasi populer.
 */
get_header();

$home_url    = home_url( '/' );
$catalog_url = get_post_type_archive_link( 'wp-manga' ) ?: home_url( '/novel/' );

// Ambil 4 novel terpopuler untuk rekomendasi penyelamat
$popular_query = null;
foreach ( array( '_wp_manga_week_views_value', '_wp_manga_month_views_value', '_wp_manga_views' ) as $v_key ) {
	$q = new WP_Query( array(
		'post_type'      => 'wp-manga',
		'post_status'    => 'publish',
		'posts_per_page' => 4,
		'meta_key'       => $v_key,
		'orderby'        => 'meta_value_num',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	) );
	if ( $q->have_posts() ) {
		$popular_query = $q;
		break;
	}
}
if ( ! $popular_query ) {
	$popular_query = new WP_Query( array(
		'post_type'      => 'wp-manga',
		'post_status'    => 'publish',
		'posts_per_page' => 4,
		'orderby'        => 'rand',
		'no_found_rows'  => true,
	) );
}
?>

<main id="idn-404-page" class="idn-home-wrap">
	<div class="idn-container">

		<section class="idn-404-card">
			<div class="idn-404-illo" aria-hidden="true">
				<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
					<path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/>
					<path d="m9.5 7.5 5 5"/>
					<path d="m14.5 7.5-5 5"/>
				</svg>
				<span class="idn-404-code">404</span>
			</div>

			<h1 class="idn-404-title">Bab atau Halaman Tidak Ditemukan</h1>
			<p class="idn-404-desc">
				Tautan yang Anda buka mungkin sudah dipindahkan, salah ketik, atau babnya sedang dalam proses pembaruan.
			</p>

			<form role="search" method="get" action="<?php echo esc_url( $home_url ); ?>" class="idn-404-search" id="idn-404-search-form">
				<input type="hidden" name="post_type" value="wp-manga">
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
					<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
				</svg>
				<input type="search" name="s" id="idn-404-search-input" placeholder="Cari judul novel lain di sini..." autocomplete="off">
				<button type="submit">Cari</button>
			</form>

			<div class="idn-404-actions">
				<a href="<?php echo esc_url( $home_url ); ?>" class="idn-404-btn-primary">Kembali ke Beranda</a>
				<a href="<?php echo esc_url( $catalog_url ); ?>" class="idn-404-btn-secondary">Buka Katalog Novel</a>
			</div>
		</section>

		<?php if ( $popular_query && $popular_query->have_posts() ) : ?>
		<section class="idn-section idn-404-rec">
			<div class="idn-section__head">
				<div>
					<h2 class="idn-section__title">Mungkin Anda Tertarik Membaca Ini</h2>
					<p class="idn-section__sub">Pilihan novel populer yang sedang ramai dibaca</p>
				</div>
				<a href="<?php echo esc_url( $catalog_url ); ?>" class="idn-section__all">Semua Novel &rarr;</a>
			</div>

			<div class="idn-404-grid">
				<?php while ( $popular_query->have_posts() ) : $popular_query->the_post();
					$pid    = get_the_ID();
					$cover  = get_the_post_thumbnail_url( $pid, 'medium_large' ) ?: get_the_post_thumbnail_url( $pid, 'full' );
					$status = get_post_meta( $pid, '_wp_manga_status', true );
					$badge  = ( $status === 'end' ) ? 'Tamat' : ( ( $status === 'on-hold' ) ? 'Hiatus' : 'OnGoing' );
					$genres = wp_get_post_terms( $pid, 'wp-manga-genre', array( 'fields' => 'names', 'number' => 2 ) );
				?>
				<article class="idn-card">
					<a href="<?php the_permalink(); ?>" class="idn-card__thumb">
						<?php if ( $cover ) : ?>
							<img src="<?php echo esc_url( $cover ); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy">
						<?php endif; ?>
						<span class="idn-card__badge <?php echo $status === 'end' ? 'is-completed' : 'is-ongoing'; ?>">
							<?php echo esc_html( $badge ); ?>
						</span>
					</a>
					<div class="idn-card__body">
						<h3 class="idn-card__title">
							<a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
						</h3>
						<?php if ( ! empty( $genres ) && ! is_wp_error( $genres ) ) : ?>
						<div class="idn-card__chapters">
							<span class="idn-ch-pill">
								<span class="idn-ch-pill__name"><?php echo esc_html( implode( ' • ', $genres ) ); ?></span>
							</span>
						</div>
						<?php endif; ?>
					</div>
				</article>
				<?php endwhile; wp_reset_postdata(); ?>
			</div>
		</section>
		<?php endif; ?>

	</div>
</main>

<script>
document.addEventListener('DOMContentLoaded', function() {
	// Jika Command Search modal tersedia, klik input langsung membuka pencarian instan
	const searchInput = document.getElementById('idn-404-search-input');
	const cmdTrigger  = document.getElementById('idn-open-cmd-search');
	if (searchInput && cmdTrigger) {
		searchInput.addEventListener('focus', function(e) {
			e.preventDefault();
			searchInput.blur();
			cmdTrigger.click();
		});
	}
});
</script>

<?php get_footer(); ?>