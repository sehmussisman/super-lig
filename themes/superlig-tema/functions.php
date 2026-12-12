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
define( 'SUPERLIG_THEME_VERSION', '0.9.6' );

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
		wp_enqueue_script( 'superlig-grafik', $uri . 'js/grafik.js', array(), $ver, $defer );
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
 * Puan tablosu bölgesinin rengi. Sağlayıcının (ESPN) renkleri birbirine çok yakın
 * pastel tonlar olduğu için bölge adına göre tokens.css'teki belirgin renk seçilir.
 * Tanınmayan bir bölgede sağlayıcının rengi (doğrulanmış hex) kullanılır.
 *
 * @param string $label    Bölge adı, ör. "Şampiyonlar Ligi ön eleme".
 * @param string $fallback Sağlayıcının rengi.
 * @return string CSS değeri (ör. "var(--zone-uel)") ya da boş.
 */
function superlig_theme_zone_color( string $label, string $fallback = '' ): string {
	$l = mb_strtolower( $label );
	if ( '' === $l ) {
		return '';
	}
	if ( false !== mb_strpos( $l, 'düşme' ) ) {
		return 'var(--zone-rel)';
	}
	if ( false !== mb_strpos( $l, 'şampiyonlar' ) ) {
		return false !== mb_strpos( $l, 'eleme' ) ? 'var(--zone-ucl-q)' : 'var(--zone-ucl)';
	}
	if ( false !== mb_strpos( $l, 'avrupa' ) ) {
		return 'var(--zone-uel)';
	}
	if ( false !== mb_strpos( $l, 'konferans' ) ) {
		return 'var(--zone-uecl)';
	}
	return (string) sanitize_hex_color( $fallback );
}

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
 * Puan eğrisi verisi: kulübün maç maç toplam puanı + aynı haftada lider, lig ortalaması, Avrupa ve düşme hattı.
 *
 * "Hafta" = takımın kaçıncı maçı. O haftanın sırası yalnızca puana göre hesaplanır (averaj yok).
 * Avrupa / düşme sıraları puan tablosundaki bölge notlarından okunur (sağlayıcının verdiği bölge bilgisi).
 *
 * @param string $team_id Sağlayıcı takım kimliği.
 * @return array<string,mixed>
 */
function superlig_theme_chart_data( string $team_id ): array {
	$seen = array();
	$cum  = array();
	$club = array();
	foreach ( array_reverse( superlig_get_fixtures( '', 'played' ) ) as $f ) {
		if ( isset( $seen[ $f['id'] ] ) || null === $f['ev_gol'] ) {
			continue;
		}
		$seen[ $f['id'] ] = true;
		foreach ( array( $f['ev_id'], $f['dep_id'] ) as $t ) {
			$res          = superlig_result_for( $f, $t );
			$prev         = empty( $cum[ $t ] ) ? 0 : (int) end( $cum[ $t ] );
			$cum[ $t ][]  = $prev + ( 'G' === $res ? 3 : ( 'B' === $res ? 1 : 0 ) );
			if ( $t === $team_id ) {
				$home   = $f['ev_id'] === $team_id;
				$club[] = array(
					'puan'  => (int) end( $cum[ $t ] ),
					'sonuc' => $res,
					'rakip' => $home ? $f['dep']['ad'] : $f['ev']['ad'],
					'yer'   => $home ? __( 'İç saha', 'superlig' ) : __( 'Deplasman', 'superlig' ),
					'skor'  => $home ? $f['ev_gol'] . '–' . $f['dep_gol'] : $f['dep_gol'] . '–' . $f['ev_gol'],
					'gun'   => $f['gun'],
				);
			}
		}
	}

	// Bölge sıraları: Avrupa = notu olan, "düşme" içermeyen en alt sıra; düşme = "düşme" notlu en üst sıra.
	$eu  = 0;
	$rel = 0;
	foreach ( superlig_get_standings_view() as $r ) {
		if ( '' === $r['bolge'] ) {
			continue;
		}
		if ( false !== mb_stripos( $r['bolge'], 'düşme' ) ) {
			$rel = $rel ? min( $rel, (int) $r['sira'] ) : (int) $r['sira'];
		} else {
			$eu = max( $eu, (int) $r['sira'] );
		}
	}
	$st   = superlig_get_team_standing( $team_id );
	$rank = $st ? (int) $st['rank_no'] : 0;

	$weeks = $cum ? max( array_map( 'count', $cum ) ) : 0;
	$lines = array(
		'lider' => array(),
		'ort'   => array(),
		'eu'    => array(),
		'rel'   => array(),
	);
	for ( $k = 1; $k <= $weeks; $k++ ) {
		$pts = array();
		foreach ( $cum as $c ) {
			$pts[] = (int) $c[ min( $k, count( $c ) ) - 1 ];
		}
		rsort( $pts );
		$lines['lider'][] = $pts[0];
		$lines['ort'][]   = round( array_sum( $pts ) / count( $pts ), 1 );
		if ( $eu && isset( $pts[ $eu - 1 ] ) ) {
			$lines['eu'][] = $pts[ $eu - 1 ];
		}
		if ( $rel && isset( $pts[ $rel - 1 ] ) ) {
			$lines['rel'][] = $pts[ $rel - 1 ];
		}
	}
	return array(
		'club'  => $club,
		'lines' => array_filter( $lines ),
		'weeks' => $weeks,
		'rank'  => $rank,
		'eu'    => $eu,
		'rel'   => $rel,
	);
}

/**
 * Sezonun puan eğrisi: saf SVG + HTML etiketler, sunucuda üretilir; JS olmadan da tam görünür.
 * JS (grafik.js) yalnızca ipucunu ekler: fare, dokunma ve ok tuşları.
 *
 * Çizgiler viewBox 0–100 alanında ve preserveAspectRatio="none" (her genişliğe yayılır, kalınlık sabit);
 * yazılar ve G/B/M işaretleri bozulmasın diye yüzde konumlu HTML öğeleridir.
 *
 * @param string $team_id Sağlayıcı takım kimliği.
 * @return void
 */
function superlig_theme_points_chart( string $team_id ): void {
	$d     = superlig_theme_chart_data( $team_id );
	$club  = $d['club'];
	$n     = count( $club );
	$weeks = max( $d['weeks'], $n );

	if ( 0 === $n ) {
		echo '<figure class="grafik grafik--bos"><div class="grafik__bos"><p>' . esc_html__( 'Henüz oynanmış maç yok.', 'superlig' ) . '</p></div></figure>';
		return;
	}

	$all  = array_merge( array_column( $club, 'puan' ), ...array_values( $d['lines'] ) );
	$top  = max( 1, (float) max( $all ) );
	$step = $top <= 30 ? 5 : 10;
	$ymax = (int) ( ceil( $top / $step ) * $step );
	$px   = static fn( int $k ): float => $weeks > 1 ? round( ( $k - 1 ) / ( $weeks - 1 ) * 100, 2 ) : 50.0;
	$py   = static fn( float $v ): float => round( 100 - $v / $ymax * 100, 2 );
	$poly = static function ( array $vals ) use ( $px, $py ): string {
		$p = array();
		foreach ( array_values( $vals ) as $i => $v ) {
			$p[] = $px( $i + 1 ) . ',' . $py( (float) $v );
		}
		return implode( ' ', $p );
	};

	$names = array(
		'lider' => __( 'Lider', 'superlig' ),
		'ort'   => __( 'Ort.', 'superlig' ),
		'eu'    => __( 'Avrupa', 'superlig' ),
		'rel'   => __( 'Düşme', 'superlig' ),
	);
	$last = end( $club );

	// Çizgi sonu etiketleri: dikeyde çakışmasın diye en az %9 aralıkla itilir (200 px yükseklikte ~18 px).
	$labels   = array();
	$labels[] = array(
		'k' => 'kulup',
		'y' => $py( $last['puan'] ),
		't' => $last['puan'] . ' P' . ( $d['rank'] ? ' · ' . $d['rank'] . '.' : '' ),
	);
	foreach ( $d['lines'] as $key => $vals ) {
		$v = (float) end( $vals );
		if ( 'lider' === $key && 1 === $d['rank'] ) {
			continue; // Kulüp zaten lider: aynı çizgi.
		}
		$labels[] = array(
			'k' => $key,
			'y' => $py( $v ),
			't' => $names[ $key ] . ' ' . number_format_i18n( $v, floor( $v ) === $v ? 0 : 1 ),
		);
	}
	usort( $labels, static fn( $a, $b ) => $a['y'] <=> $b['y'] );
	$gap = 9;
	for ( $i = 1, $c = count( $labels ); $i < $c; $i++ ) {
		$labels[ $i ]['y'] = max( $labels[ $i ]['y'], $labels[ $i - 1 ]['y'] + $gap );
	}
	$over = $labels ? end( $labels )['y'] - 100 : 0;
	if ( $over > 0 ) {
		foreach ( $labels as &$l ) {
			$l['y'] = max( 0, $l['y'] - $over );
		}
		unset( $l );
	}

	$desc = sprintf(
		/* translators: 1: hafta 2: puan 3: sıra */
		__( '%1$d maçta %2$d puan, %3$d. sırada.', 'superlig' ),
		$n,
		$last['puan'],
		$d['rank']
	);
	if ( ! empty( $d['lines']['lider'] ) ) {
		$desc .= ' ' . sprintf( /* translators: %d: puan */ __( 'Lider %d puanda.', 'superlig' ), (int) end( $d['lines']['lider'] ) );
	}
	$letters = array(
		'G' => __( 'galibiyet', 'superlig' ),
		'B' => __( 'beraberlik', 'superlig' ),
		'M' => __( 'mağlubiyet', 'superlig' ),
	);
	?>
	<figure class="grafik" data-grafik>
		<div class="grafik__cerceve">
			<div class="grafik__y num" aria-hidden="true">
				<?php for ( $g = 0; $g <= $ymax; $g += $step ) : ?>
					<span style="top:<?php echo esc_attr( (string) $py( $g ) ); ?>%"><?php echo (int) $g; ?></span>
				<?php endfor; ?>
			</div>

			<div class="grafik__alan" data-grafik-alan tabindex="0" role="group" aria-label="<?php esc_attr_e( 'Puan eğrisi. Haftalar arasında ok tuşlarıyla gezinin.', 'superlig' ); ?>">
				<svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-labelledby="grafik-baslik grafik-ozet" focusable="false">
					<title id="grafik-baslik"><?php esc_html_e( 'Sezonun puan eğrisi', 'superlig' ); ?></title>
					<desc id="grafik-ozet"><?php echo esc_html( $desc ); ?></desc>
					<?php for ( $g = 0; $g <= $ymax; $g += $step ) : ?>
						<line class="grafik__izgara" x1="0" x2="100" y1="<?php echo esc_attr( (string) $py( $g ) ); ?>" y2="<?php echo esc_attr( (string) $py( $g ) ); ?>" />
					<?php endfor; ?>
					<?php foreach ( array( 'rel', 'eu', 'ort', 'lider' ) as $key ) : ?>
						<?php if ( ! empty( $d['lines'][ $key ] ) ) : ?>
							<polyline class="grafik__cizgi grafik__cizgi--<?php echo esc_attr( $key ); ?>" points="<?php echo esc_attr( $poly( $d['lines'][ $key ] ) ); ?>" />
						<?php endif; ?>
					<?php endforeach; ?>
					<polyline class="grafik__cizgi grafik__cizgi--kulup" points="<?php echo esc_attr( $poly( array_column( $club, 'puan' ) ) ); ?>" />
				</svg>
				<?php
				foreach ( $club as $i => $s ) :
					$k   = $i + 1;
					$tip = sprintf( '%d. hafta · %s · %s (%s) · %s %s · %d P', $k, $s['gun'], $s['rakip'], $s['yer'], $s['sonuc'], $s['skor'], $s['puan'] );
					if ( isset( $d['lines']['lider'][ $i ] ) ) {
						$tip .= ' · ' . $names['lider'] . ' ' . (int) $d['lines']['lider'][ $i ];
					}
					?>
					<span class="grafik__isaret grafik__isaret--<?php echo esc_attr( strtolower( $s['sonuc'] ) ); ?>" style="left:<?php echo esc_attr( (string) $px( $k ) ); ?>%;top:<?php echo esc_attr( (string) $py( $s['puan'] ) ); ?>%" data-ipucu="<?php echo esc_attr( $tip ); ?>" aria-hidden="true"></span>
				<?php endforeach; ?>
				<span class="grafik__kilavuz" data-kilavuz hidden></span>
				<p class="grafik__ipucu num" data-ipucu-kutu aria-live="polite" hidden></p>
				<span class="grafik__ortu" aria-hidden="true"></span>
			</div>

			<div class="grafik__etiketler num" aria-hidden="true">
				<?php foreach ( $labels as $l ) : ?>
					<span class="grafik__etiket grafik__etiket--<?php echo esc_attr( $l['k'] ); ?>" style="top:<?php echo esc_attr( (string) $l['y'] ); ?>%"><?php echo esc_html( $l['t'] ); ?></span>
				<?php endforeach; ?>
			</div>

			<div class="grafik__x num" aria-hidden="true">
				<?php for ( $k = 1; $k <= $weeks; $k++ ) : ?>
					<?php if ( 1 === $k || 0 === $k % 5 || ( $k === $weeks && $k % 5 > 2 ) ) : ?>
						<span style="left:<?php echo esc_attr( (string) $px( $k ) ); ?>%"><?php echo (int) $k; ?></span>
					<?php endif; ?>
				<?php endfor; ?>
			</div>
		</div>

		<figcaption class="grafik__aciklama">
			<span class="grafik__lejant"><span class="grafik__isaret grafik__isaret--g" aria-hidden="true"></span>G <?php echo esc_html( $letters['G'] ); ?></span>
			<span class="grafik__lejant"><span class="grafik__isaret grafik__isaret--b" aria-hidden="true"></span>B <?php echo esc_html( $letters['B'] ); ?></span>
			<span class="grafik__lejant"><span class="grafik__isaret grafik__isaret--m" aria-hidden="true"></span>M <?php echo esc_html( $letters['M'] ); ?></span>
			<span class="grafik__not">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: Avrupa sırası 2: düşme sırası */
						__( 'X: hafta (takımın maç sayısı) · Y: toplam puan. İnce çizgiler lider ve lig ortalaması; kesikli çizgiler o haftaki %1$d. (Avrupa) ve %2$d. (düşme) sıranın puanı. Haftalık sıra yalnızca puana göredir.', 'superlig' ),
						$d['eu'],
						$d['rel']
					)
				);
				?>
			</span>
		</figcaption>

		<details class="grafik__tablo">
			<summary><?php esc_html_e( 'Tablo olarak göster', 'superlig' ); ?></summary>
			<div class="tablo-kap">
				<table class="tablo num">
					<caption class="sr-only"><?php esc_html_e( 'Hafta hafta puan', 'superlig' ); ?></caption>
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Hafta', 'superlig' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Rakip', 'superlig' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Sonuç', 'superlig' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Puan', 'superlig' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Lider', 'superlig' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Lig ort.', 'superlig' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $club as $i => $s ) : ?>
							<tr>
								<th scope="row"><?php echo (int) ( $i + 1 ); ?></th>
								<td><?php echo esc_html( $s['rakip'] . ' (' . $s['yer'] . ')' ); ?></td>
								<td><?php echo esc_html( $s['sonuc'] . ' ' . $s['skor'] ); ?></td>
								<td><?php echo (int) $s['puan']; ?></td>
								<td><?php echo isset( $d['lines']['lider'][ $i ] ) ? (int) $d['lines']['lider'][ $i ] : '—'; ?></td>
								<td><?php echo isset( $d['lines']['ort'][ $i ] ) ? esc_html( number_format_i18n( (float) $d['lines']['ort'][ $i ], 1 ) ) : '—'; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</details>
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
