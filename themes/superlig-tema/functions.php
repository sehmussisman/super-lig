<?php
/**
 * Süper Lig Atlası teması: temel kurulum.
 *
 * Tema veriyi SADECE superlig-core eklentisinin REST uçlarından veya
 * PHP yardımcı fonksiyonlarından okur. Dış API'ye asla gitmez.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

// Tema sürümü. CSS/JS dosyalarının önbellek kırma parametresi olarak kullanılacak.
define( 'SUPERLIG_THEME_VERSION', '0.1.0' );

/**
 * Tema özelliklerini açar.
 *
 * @return void
 */
function superlig_theme_setup(): void {
	// Çeviri dosyaları (ileride gerekirse) languages/ klasöründen yüklenir.
	load_theme_textdomain( 'superlig', get_template_directory() . '/languages' );

	// <title> etiketini WordPress yönetsin.
	add_theme_support( 'title-tag' );

	// Formlar, galeriler vb. için modern HTML5 işaretlemesi.
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' )
	);
}
add_action( 'after_setup_theme', 'superlig_theme_setup' );
