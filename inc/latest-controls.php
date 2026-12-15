<?php
/**
 * Modul Kontrol Seksi "Rilis Terbaru" di Halaman Depan - Idnoveland
 * Fitur: Tombol Acak Daftar Update (+ Reset Urutan) & 3 Gaya Tampilan
 * Urutan & Default: 1. List Simple + Cover (Default), 2. Grid, 3. List Ringkas [Judul - Chapter].
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Muat CSS & JS khusus pada halaman depan (Beranda).
 */
add_action( 'wp_enqueue_scripts', function() {
	if ( ! is_front_page() && ! is_home() ) {
		return;
	}

	$dir_uri  = get_stylesheet_directory_uri();
	$dir_path = get_stylesheet_directory();

	$css_file = $dir_path . '/assets/css/latest-controls.css';
	$js_file  = $dir_path . '/assets/js/latest-controls.js';

	if ( file_exists( $css_file ) ) {
		wp_enqueue_style(
			'idn-latest-controls-css',
			$dir_uri . '/assets/css/latest-controls.css',
			array(),
			filemtime( $css_file )
		);
	}

	if ( file_exists( $js_file ) ) {
		wp_enqueue_script(
			'idn-latest-controls-js',
			$dir_uri . '/assets/js/latest-controls.js',
			array(),
			filemtime( $js_file ),
			true
		);
	}
}, 31 );

/**
 * Set preferensi tampilan lebih awal (default: list-thumb / List Simple dengan Cover).
 */
add_action( 'wp_head', function() {
	if ( ! is_front_page() && ! is_home() ) {
		return;
	}
	?>
	<script>
	(function() {
		try {
			var v = localStorage.getItem('idn_home_latest_view_v2');
			if (v !== 'list-thumb' && v !== 'grid' && v !== 'list-text') {
				v = 'list-thumb';
			}
			document.documentElement.setAttribute('data-idn-latest-view', v);
		} catch (e) {}
	})();
	</script>
	<?php
}, 5 );
