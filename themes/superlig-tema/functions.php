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

/**
 * Eklenti etkin mi? Değilse tema çökmeden "veri yok" durumunu gösterir.
 *
 * @return bool
 */
function superlig_theme_has_core(): bool {
	return function_exists( 'superlig_get_teams' );
}

/**
 * CSS ve JS: sadece gereken sayfada, wp_enqueue_* ile.
 *
 * @return void
 */
function superlig_theme_assets(): void {
	$uri = get_template_directory_uri() . '/assets/';
	$ver = SUPERLIG_THEME_VERSION;

	wp_enqueue_style( 'superlig-fonts', $uri . 'css/fonts.css', array(), $ver );
	wp_enqueue_style( 'superlig-tokens', $uri . 'css/tokens.css', array( 'superlig-fonts' ), $ver );
	wp_enqueue_style( 'superlig-base', $uri . 'css/base.css', array( 'superlig-tokens' ), $ver );
	wp_enqueue_style( 'superlig-components', $uri . 'css/components.css', array( 'superlig-base' ), $ver );

	// Leaflet ve harita SADECE ana sayfada.
	if ( is_front_page() && superlig_theme_has_core() ) {
		wp_enqueue_style( 'leaflet', $uri . 'vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_enqueue_script( 'leaflet', $uri . 'vendor/leaflet/leaflet.js', array(), '1.9.4', array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_enqueue_script( 'superlig-harita', $uri . 'js/harita.js', array( 'leaflet' ), $ver, array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_add_inline_script(
			'superlig-harita',
			'window.SUPERLIG_MAP = ' . wp_json_encode(
				array(
					'restUrl' => esc_url_raw( rest_url( 'superlig/v1/harita' ) ),
					'geoUrl'  => esc_url_raw( $uri . 'geo/tr-iller.geojson' ),
				)
			) . ';',
			'before'
		);
	}

	// Sekmeler SADECE kulüp sayfasında.
	if ( is_singular( 'takim' ) ) {
		wp_enqueue_script( 'superlig-sekmeler', $uri . 'js/sekmeler.js', array(), $ver, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}
}
add_action( 'wp_enqueue_scripts', 'superlig_theme_assets' );

/**
 * İlk ekranda kullanılan iki fontu önceden yükle (metin daha erken görünür).
 *
 * @return void
 */
function superlig_theme_preload_fonts(): void {
	$fonts = array( 'inter-latin-400-normal.woff2', 'barlow-condensed-latin-700-normal.woff2' );
	foreach ( $fonts as $font ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( get_template_directory_uri() . '/assets/fonts/' . $font )
		);
	}
}
add_action( 'wp_head', 'superlig_theme_preload_fonts', 1 );

/**
 * Kulüp renk değişkenlerini satır içi stil olarak döndürür (değerler temizlenmiş hex).
 *
 * @param array<string,mixed> $team superlig_get_team() çıktısı.
 * @return string Kaçışlanmış style özniteliği değeri.
 */
function superlig_theme_club_style( array $team ): string {
	$vars = array(
		'--c1'          => $team['renk_1'] ?? '',
		'--c2'          => $team['renk_2'] ?? '',
		'--ct'          => $team['metin_1'] ?? '',
		'--club-1'      => $team['renk_1'] ?? '',
		'--club-2'      => $team['renk_2'] ?? '',
		'--club-text'   => $team['metin_1'] ?? '',
		'--club-accent' => $team['vurgu'] ?? '',
	);
	$out = '';
	foreach ( $vars as $name => $value ) {
		$hex = sanitize_hex_color( (string) $value );
		if ( $hex ) {
			$out .= $name . ':' . $hex . ';';
		}
	}
	return esc_attr( $out );
}

/**
 * Kulüp monogram rozeti.
 *
 * @param array<string,mixed> $team Kulüp verisi.
 * @param string              $size '', 'kucuk' veya 'buyuk'.
 * @return void
 */
function superlig_theme_badge( array $team, string $size = '' ): void {
	$class = 'rozet' . ( $size ? ' rozet--' . $size : '' );
	printf(
		'<span class="%1$s" style="%2$s" aria-hidden="true">%3$s</span>',
		esc_attr( $class ),
		superlig_theme_club_style( $team ), // Zaten kaçışlanmış.
		esc_html( (string) $team['kisa_ad'] )
	);
}

/**
 * Sayı biçimi (Türkçe binlik ayırıcı).
 *
 * @param int $n Sayı.
 * @return string
 */
function superlig_theme_number( int $n ): string {
	return number_format_i18n( $n );
}

/**
 * Canlı veri olmadığında gösterilen boş durum kutusu.
 *
 * @param string $title Başlık.
 * @param string $text  Açıklama.
 * @return void
 */
function superlig_theme_empty( string $title, string $text ): void {
	printf(
		'<div class="bos-durum" role="status"><strong>%1$s</strong><p>%2$s</p></div>',
		esc_html( $title ),
		esc_html( $text )
	);
}

/**
 * <html> etiketine "js" sınıfı ekleyen küçük satır içi betik (JS yoksa paneller açık kalır).
 *
 * @return void
 */
function superlig_theme_js_class(): void {
	wp_print_inline_script_tag( "document.documentElement.classList.add('js');" );
}
add_action( 'wp_head', 'superlig_theme_js_class', 0 );
