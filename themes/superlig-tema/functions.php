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
define( 'SUPERLIG_THEME_VERSION', '0.9.3' );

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
	wp_enqueue_style( 'superlig-sahne', $uri . 'css/sahne.css', array( 'superlig-components' ), $ver );

	$defer = array( 'strategy' => 'defer', 'in_footer' => true );
	$ml    = trim( (string) @file_get_contents( get_template_directory() . '/assets/vendor/maplibre/VERSION' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

	// Genel efektler her sayfada (küçük dosya).
	wp_enqueue_script( 'superlig-efektler', $uri . 'js/efektler.js', array(), $ver, $defer );

	// 3D harita: ana sayfada tam sahne, kulüp sayfasında stadyum görünümü.
	$needs_map = ( is_front_page() || is_singular( 'takim' ) ) && superlig_theme_has_core();
	if ( $needs_map ) {
		wp_enqueue_style( 'maplibre', $uri . 'vendor/maplibre/maplibre-gl.css', array(), $ml );
		wp_enqueue_script( 'maplibre', $uri . 'vendor/maplibre/maplibre-gl.js', array(), $ml, $defer );
		$handle = is_front_page() ? 'superlig-harita3d' : 'superlig-stadyum3d';
		$file   = is_front_page() ? 'js/harita3d.js' : 'js/stadyum3d.js';
		wp_enqueue_script( $handle, $uri . $file, array( 'maplibre' ), $ver, $defer );
		wp_add_inline_script(
			$handle,
			'window.SUPERLIG_MAP = ' . wp_json_encode(
				array(
					'restUrl'     => esc_url_raw( rest_url( 'superlig/v1/harita' ) ),
					'geoUrl'      => esc_url_raw( $uri . 'geo/tr-iller.geojson' ),
					// Harita karoları (görsel altlık): OpenFreeMap, OSM verisi. Veri değil, sadece görüntü.
					'tiles'       => 'https://tiles.openfreemap.org/planet',
					// "Harita" modu: OpenFreeMap Liberty (Google Haritalar benzeri açık stil, 3D binalar).
					'mapStyle'    => 'https://tiles.openfreemap.org/styles/liberty',
					'glyphs'      => 'https://tiles.openfreemap.org/fonts/{fontstack}/{range}.pbf',
					'attribution' => '<a href="https://openfreemap.org" target="_blank" rel="noopener">OpenFreeMap</a> © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
					// Uydu görüntüsü: Esri World Imagery (anahtarsız, ticari olmayan kullanım, atıf zorunlu).
					'imagery'            => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
					'imageryAttribution' => 'Görüntü © <a href="https://www.esri.com" target="_blank" rel="noopener">Esri</a>, Maxar, Earthstar Geographics',
					// Arazi yüksekliği: AWS Open Data Terrain Tiles (Mapzen, SRTM vb.).
					'dem'                => 'https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png',
					'demAttribution'     => 'Arazi: <a href="https://registry.opendata.aws/terrain-tiles/" target="_blank" rel="noopener">AWS Terrain Tiles</a>',
				)
			) . ';',
			'before'
		);
	}

	// Sekmeler SADECE kulüp sayfasında.
	if ( is_singular( 'takim' ) ) {
		wp_enqueue_script( 'superlig-sekmeler', $uri . 'js/sekmeler.js', array(), $ver, $defer );
		wp_enqueue_script( 'superlig-tablo', $uri . 'js/tablo.js', array(), $ver, $defer );
		wp_enqueue_script( 'superlig-oyuncu', $uri . 'js/oyuncu.js', array(), $ver, $defer );
	}

	// Kaydırmaya bağlı hareket (GSAP, yerel kopya): yalnızca ana sayfa ve kulüp sayfası.
	// Eklentiler (SplitText) yalnızca kullanan sahne eklendiğinde yüklenir.
	if ( is_front_page() || is_singular( 'takim' ) ) {
		$gsap = trim( (string) @file_get_contents( get_template_directory() . '/assets/vendor/gsap/VERSION' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_enqueue_script( 'gsap', $uri . 'vendor/gsap/gsap.min.js', array(), $gsap, $defer );
		wp_enqueue_script( 'gsap-scrolltrigger', $uri . 'vendor/gsap/ScrollTrigger.min.js', array( 'gsap' ), $gsap, $defer );
		wp_enqueue_script( 'gsap-customease', $uri . 'vendor/gsap/CustomEase.min.js', array( 'gsap' ), $gsap, $defer );
		wp_enqueue_script( 'superlig-hareket', $uri . 'js/hareket.js', array( 'gsap', 'gsap-scrolltrigger', 'gsap-customease' ), $ver, $defer );
		if ( is_front_page() ) {
			wp_enqueue_script( 'superlig-hareket-ana', $uri . 'js/hareket-ana.js', array( 'superlig-hareket' ), $ver, $defer );
			// Kulüp sergisi: ScrollTrigger + SplitText (dev kulüp adı harf harf).
			wp_enqueue_script( 'gsap-splittext', $uri . 'vendor/gsap/SplitText.min.js', array( 'gsap' ), $gsap, $defer );
			wp_enqueue_script( 'superlig-sergi', $uri . 'js/sergi.js', array( 'superlig-hareket', 'gsap-splittext' ), $ver, $defer );
		} else {
			// Kulüp sayfası: yapışkan kimlik + tarihçe girişi. Sekmelerden sonra çalışır.
			wp_enqueue_script( 'superlig-hareket-kulup', $uri . 'js/hareket-kulup.js', array( 'superlig-hareket', 'superlig-sekmeler' ), $ver, $defer );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'superlig_theme_assets' );

/**
 * İlk ekranda kullanılan fontları (latin + Türkçe harfler için latin-ext) önceden yükle.
 *
 * @return void
 */
function superlig_theme_preload_fonts(): void {
	// latin-ext: Türkçe harfler (İ, Ş, Ğ, ı) bu dosyalarda; geç gelirse başlıklar yeniden dizilir (CLS).
	$fonts = array( 'inter-latin-400-normal.woff2', 'inter-latin-ext-400-normal.woff2', 'barlow-condensed-latin-700-normal.woff2', 'barlow-condensed-latin-ext-700-normal.woff2' );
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
		'--ca'          => $team['vurgu'] ?? '',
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
	if ( ! empty( $team['logo'] ) ) {
		printf(
			'<span class="%1$s rozet--logo" style="%2$s" aria-hidden="true"><img src="%3$s" alt="" loading="lazy" decoding="async" width="64" height="64"></span>',
			esc_attr( $class ),
			superlig_theme_club_style( $team ), // Zaten kaçışlanmış.
			esc_url( $team['logo'] )
		);
		return;
	}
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
 * Sayarak artan sayı. Ekran okuyucu yalnızca son değeri okur (sr-only);
 * görünen kopya animasyon sırasında değişir ve aria-hidden'dır. JS yoksa ikisi de son değeri gösterir.
 *
 * @param int $n Son değer.
 * @return void
 */
function superlig_theme_counter( int $n ): void {
	$text = superlig_theme_number( $n );
	printf(
		'<span class="sr-only">%1$s</span><span class="sayac" data-sayac="%2$d" aria-hidden="true">%1$s</span>',
		esc_html( $text ),
		(int) $n
	);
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

/**
 * Sayfa geçişi (View Transitions) sözlerini sessizce yakalar.
 *
 * Neden burada: Chrome bir sayfa geçişini atladığında (ör. sekme arka plandayken) kendi oluşturduğu
 * geçiş nesnesinin sözlerini reddeder; kimse dinlemediği için konsola "InvalidStateError: Transition was
 * aborted" diye düşer. Gezinme yine normal tamamlanır. pagereveal ilk çizimden önce tetiklendiği için
 * betik head'de olmalı (defer betikler yetişmez).
 * Yalnızca pageswap / pagereveal olayındaki event.viewTransition'ın ready, finished ve
 * updateCallbackDone sözleri yakalanır; genel bir hata yakalayıcı YOK, başka hiçbir hata susturulmaz.
 * Tarayıcı desteklemiyorsa veya hareket azaltılmışsa event.viewTransition yoktur ve hiçbir şey yapılmaz.
 *
 * @return void
 */
function superlig_theme_view_transition_guard(): void {
	$js = <<<'JS'
/* Sayfa geçişi atlanınca Chrome'un reddettiği geçiş sözlerini yakala (yalnızca bunları). */
(function () {
	function guard(e) {
		var vt = e.viewTransition;
		if (!vt) return;
		['ready', 'finished', 'updateCallbackDone'].forEach(function (k) {
			if (vt[k] && typeof vt[k].catch === 'function') vt[k].catch(function () {});
		});
	}
	window.addEventListener('pageswap', guard);
	window.addEventListener('pagereveal', guard);
})();
JS;
	wp_print_inline_script_tag( $js );
}
add_action( 'wp_head', 'superlig_theme_view_transition_guard', 0 );


/**
 * Form çipleri (G/B/M): renk + harf + başlık; renk tek başına anlam taşımaz.
 *
 * @param string $form Ör. "GGBMG".
 * @return void
 */
function superlig_theme_form( string $form ): void {
	if ( '' === $form ) {
		echo '<span class="form form--bos">—</span>';
		return;
	}
	$names = array(
		'G' => __( 'Galibiyet', 'superlig' ),
		'B' => __( 'Beraberlik', 'superlig' ),
		'M' => __( 'Mağlubiyet', 'superlig' ),
	);
	echo '<span class="form">';
	foreach ( str_split( $form ) as $ch ) {
		printf( '<abbr class="form__mac form__mac--%1$s" title="%2$s">%3$s</abbr>', esc_attr( strtolower( $ch ) ), esc_attr( $names[ $ch ] ?? $ch ), esc_html( $ch ) );
	}
	echo '</span>';
}

/**
 * "Kaynak · Son güncelleme" satırı; 24 saatten eskiyse uyarı rozeti.
 *
 * @return void
 */
function superlig_theme_source_line(): void {
	if ( ! superlig_theme_has_core() ) {
		return;
	}
	$m = superlig_data_meta();
	if ( ! $m['son_guncelleme'] ) {
		echo '<span class="kaynak">' . esc_html__( 'Henüz senkronize edilmedi', 'superlig' ) . '</span>';
		return;
	}
	$ts    = strtotime( $m['son_guncelleme'] );
	$stale = ( time() - $ts ) > DAY_IN_SECONDS;
	printf(
		'<span class="kaynak"><span class="kaynak__nokta" aria-hidden="true"></span>%1$s%2$s</span>',
		esc_html( sprintf( /* translators: 1: kaynak 2: tarih */ __( 'Kaynak: %1$s · Son güncelleme %2$s', 'superlig' ), $m['kaynak'], wp_date( 'j M H:i', $ts ) ) ),
		$stale ? ' <span class="uyari-rozet">⚠ ' . esc_html__( 'Veri 24 saatten eski', 'superlig' ) . '</span>' : ''
	);
}

/**
 * Hafta hafta toplam puan grafiği (saf SVG, JS gerekmez, ekran okuyucu için tablo özeti).
 *
 * @param array<int,array{hafta:int,puan:int,sonuc:string,rakip:string}> $series Seri.
 * @return void
 */
function superlig_theme_points_chart( array $series ): void {
	if ( count( $series ) < 2 ) {
		return;
	}
	$w     = 640;
	$h     = 220;
	$pad   = 28;
	$n     = count( $series );
	$max   = max( 3, (int) ceil( max( array_column( $series, 'puan' ) ) / 5 ) * 5 );
	$x     = static fn( int $i ) => $pad + ( $w - 2 * $pad ) * ( $i / max( 1, $n - 1 ) );
	$y     = static fn( int $p ) => $h - $pad - ( $h - 2 * $pad ) * ( $p / $max );
	$pts   = array();
	foreach ( $series as $i => $s ) {
		$pts[] = round( $x( $i ), 1 ) . ',' . round( $y( $s['puan'] ), 1 );
	}
	$line = implode( ' ', $pts );
	$area = $line . ' ' . round( $x( $n - 1 ), 1 ) . ',' . ( $h - $pad ) . ' ' . $pad . ',' . ( $h - $pad );
	$last = end( $series );
	?>
	<figure class="grafik">
		<svg viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h; ?>" role="img" aria-labelledby="grafik-baslik grafik-ozet" preserveAspectRatio="none">
			<title id="grafik-baslik"><?php esc_html_e( 'Hafta hafta toplam puan', 'superlig' ); ?></title>
			<desc id="grafik-ozet"><?php echo esc_html( sprintf( /* translators: 1: hafta 2: puan */ __( '%1$d haftada %2$d puan.', 'superlig' ), $n, $last['puan'] ) ); ?></desc>
			<?php for ( $g = 0; $g <= $max; $g += 5 ) : ?>
				<line class="grafik__izgara" x1="<?php echo (int) $pad; ?>" x2="<?php echo (int) ( $w - $pad ); ?>" y1="<?php echo esc_attr( (string) round( $y( $g ), 1 ) ); ?>" y2="<?php echo esc_attr( (string) round( $y( $g ), 1 ) ); ?>" />
				<text class="grafik__eksen" x="4" y="<?php echo esc_attr( (string) round( $y( $g ) + 4, 1 ) ); ?>"><?php echo (int) $g; ?></text>
			<?php endfor; ?>
			<polygon class="grafik__alan" points="<?php echo esc_attr( $area ); ?>" />
			<polyline class="grafik__cizgi" points="<?php echo esc_attr( $line ); ?>" pathLength="1" />
			<?php foreach ( $series as $i => $s ) : ?>
				<circle class="grafik__nokta grafik__nokta--<?php echo esc_attr( strtolower( $s['sonuc'] ) ); ?>" cx="<?php echo esc_attr( (string) round( $x( $i ), 1 ) ); ?>" cy="<?php echo esc_attr( (string) round( $y( $s['puan'] ), 1 ) ); ?>" r="5"><title><?php echo esc_html( sprintf( '%d. hafta · %s · %s · %d P', $s['hafta'], $s['rakip'], $s['sonuc'], $s['puan'] ) ); ?></title></circle>
			<?php endforeach; ?>
		</svg>
		<figcaption class="kaynak"><?php esc_html_e( 'Noktalar: yeşil galibiyet, gri beraberlik, kırmızı mağlubiyet (üzerine gelince ayrıntı).', 'superlig' ); ?></figcaption>
	</figure>
	<?php
}


/**
 * Kaynak atfı satırı (Wikipedia vb.). Metin alıntılarında CC BY-SA lisans bağlantısı eklenir.
 *
 * @param array{url:string,tarih:string}|null $src     Kaynak.
 * @param string                              $label   Ne için (ör. "Metin").
 * @param bool                                $license CC BY-SA 4.0 notu.
 * @return void
 */
function superlig_theme_cite( ?array $src, string $label, bool $license = false ): void {
	if ( ! $src || empty( $src['url'] ) ) {
		return;
	}
	$host = (string) wp_parse_url( $src['url'], PHP_URL_HOST );
	$name = str_contains( $host, 'wikipedia.org' ) ? 'Wikipedia (' . strtok( $host, '.' ) . ')' : $host;
	echo '<p class="kaynak kaynak--atif">';
	if ( '' !== $label ) {
		echo esc_html( $label ) . ': ';
	}
	printf( '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( $src['url'] ), esc_html( $name ) );
	if ( ! empty( $src['tarih'] ) ) {
		echo ' · ' . esc_html( sprintf( /* translators: %s: tarih */ __( 'erişim %s', 'superlig' ), wp_date( 'j M Y', strtotime( $src['tarih'] . ' 12:00' ) ) ) );
	}
	if ( $license ) {
		echo ' · <a href="https://creativecommons.org/licenses/by-sa/4.0/deed.tr" target="_blank" rel="noopener license">CC BY-SA 4.0</a>';
	}
	echo '</p>';
}
