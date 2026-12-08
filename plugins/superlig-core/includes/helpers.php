<?php
/**
 * Temanın da kullandığı PHP yardımcı fonksiyonları.
 *
 * Tema veriyi SADECE bu fonksiyonlardan veya REST uçlarından okur.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plaka koduna göre il terimini bulur.
 *
 * @param int $plaka Plaka kodu (1–81).
 * @return WP_Term|null
 */
function superlig_get_province_term( int $plaka ): ?WP_Term {
	$terms = get_terms(
		array(
			'taxonomy'   => 'il',
			'hide_empty' => false,
			'number'     => 1,
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 81 terimlik küçük tablo.
				array(
					'key'   => 'plaka',
					'value' => $plaka,
				),
			),
		)
	);
	return ( ! is_wp_error( $terms ) && ! empty( $terms ) ) ? $terms[0] : null;
}

/**
 * Hex rengin göreli parlaklığı (WCAG formülü).
 *
 * @param string $hex #RRGGBB.
 * @return float 0 (siyah) – 1 (beyaz).
 */
function superlig_luminance( string $hex ): float {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$rgb = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	$lin = array_map(
		static function ( $c ) {
			$c = $c / 255;
			return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		},
		$rgb
	);
	return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
}

/**
 * İki renk arasındaki kontrast oranı (1–21).
 *
 * @param string $a #RRGGBB.
 * @param string $b #RRGGBB.
 * @return float
 */
function superlig_contrast( string $a, string $b ): float {
	$la = superlig_luminance( $a );
	$lb = superlig_luminance( $b );
	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

/**
 * Kulüp rengi üzerine yazılacak metin rengi: beyaz mı koyu mu (kontrastı yüksek olan).
 *
 * @param string $bg Arka plan rengi.
 * @return string
 */
function superlig_text_on( string $bg ): string {
	return superlig_contrast( $bg, '#FFFFFF' ) >= superlig_contrast( $bg, '#0B1220' ) ? '#FFFFFF' : '#0B1220';
}

/**
 * Koyu zemin üzerinde çizgi/vurgu için kullanılabilecek kulüp rengi (≥ 3:1).
 *
 * Kural: renk_1 yeterliyse o, değilse renk_2, o da değilse renk_1 açılır.
 *
 * @param string $c1 Birinci renk.
 * @param string $c2 İkinci renk.
 * @return string
 */
function superlig_club_accent( string $c1, string $c2 ): string {
	$bg = '#0B1220';
	if ( superlig_contrast( $c1, $bg ) >= 3 ) {
		return $c1;
	}
	if ( superlig_contrast( $c2, $bg ) >= 3 ) {
		return $c2;
	}
	// renk_1'i beyaza doğru adım adım karıştır.
	$hex = ltrim( $c1, '#' );
	$rgb = array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	for ( $t = 0.1; $t <= 1.0; $t += 0.1 ) {
		$mix = sprintf(
			'#%02X%02X%02X',
			(int) round( $rgb[0] + ( 255 - $rgb[0] ) * $t ),
			(int) round( $rgb[1] + ( 255 - $rgb[1] ) * $t ),
			(int) round( $rgb[2] + ( 255 - $rgb[2] ) * $t )
		);
		if ( superlig_contrast( $mix, $bg ) >= 3 ) {
			return $mix;
		}
	}
	return '#E2E8F0';
}

/**
 * Aktif sezon (ayardan; yoksa varsayılan).
 *
 * @return string
 */
function superlig_active_season(): string {
	return (string) get_option( 'superlig_active_season', '2026-27' );
}

/**
 * Bir kulübün tüm görüntüleme verisi (PHP ve REST ortak biçimi).
 *
 * @param int|WP_Post $post Kulüp.
 * @return array<string,mixed>|null
 */
function superlig_get_team( $post ): ?array {
	$post = get_post( $post );
	if ( ! $post || 'takim' !== $post->post_type ) {
		return null;
	}
	$id = $post->ID;
	$c1 = sanitize_hex_color( (string) get_post_meta( $id, 'renk_1', true ) );
	$c2 = sanitize_hex_color( (string) get_post_meta( $id, 'renk_2', true ) );
	$c1 = $c1 ? $c1 : '#334155';
	$c2 = $c2 ? $c2 : '#E2E8F0';

	$stadium    = null;
	$stadium_id = absint( get_post_meta( $id, 'stadyum_id', true ) );
	if ( $stadium_id && 'stadyum' === get_post_type( $stadium_id ) ) {
		$terms   = get_the_terms( $stadium_id, 'il' );
		$il      = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
		$lat     = get_post_meta( $stadium_id, 'lat', true );
		$lng     = get_post_meta( $stadium_id, 'lng', true );
		$stadium = array(
			'id'         => $stadium_id,
			'ad'         => get_the_title( $stadium_id ),
			'kapasite'   => absint( get_post_meta( $stadium_id, 'kapasite', true ) ),
			'acilis'     => absint( get_post_meta( $stadium_id, 'acilis_yili', true ) ),
			'lat'        => '' !== $lat ? (float) $lat : null,
			'lng'        => '' !== $lng ? (float) $lng : null,
			'kaynak'     => (string) get_post_meta( $stadium_id, 'koordinat_kaynagi', true ),
			'il'         => $il ? $il->name : '',
			'il_plaka'   => $il ? absint( get_term_meta( $il->term_id, 'plaka', true ) ) : 0,
		);
	}

	$standing = superlig_get_team_standing( (string) get_post_meta( $id, 'api_team_id', true ) );

	$name = get_the_title( $id );
	$code = (string) get_post_meta( $id, 'kisa_ad', true );

	return array(
		'id'            => $id,
		'ad'            => $name,
		'kisa_ad'       => '' !== $code ? $code : mb_strtoupper( mb_substr( $name, 0, 3 ) ),
		'url'           => get_permalink( $id ),
		'kurulus_yili'  => absint( get_post_meta( $id, 'kurulus_yili', true ) ),
		'teknik_direktor' => (string) get_post_meta( $id, 'teknik_direktor', true ),
		'renk_1'        => $c1,
		'renk_2'        => $c2,
		'metin_1'       => superlig_text_on( $c1 ),
		'metin_2'       => superlig_text_on( $c2 ),
		'vurgu'         => superlig_club_accent( $c1, $c2 ),
		'kupalar'       => array(
			'lig'        => (string) get_post_meta( $id, 'lig_sampiyonlugu', true ),
			'kupa'       => (string) get_post_meta( $id, 'kupa_sampiyonlugu', true ),
			'super_kupa' => (string) get_post_meta( $id, 'super_kupa', true ),
		),
		'kaynak'        => (string) get_post_meta( $id, 'kaynak', true ),
		'ligde'         => '1' === (string) get_post_meta( $id, 'bu_sezon_ligde', true ),
		'stadyum'       => $stadium,
		'sira'          => $standing['rank_no'] ?? null,
		'puan'          => $standing['points'] ?? null,
		'form'          => $standing['form'] ?? '',
	);
}

/**
 * Bu sezon ligdeki kulüpler (ada göre sıralı).
 *
 * @return array<int,array<string,mixed>>
 */
function superlig_get_teams(): array {
	$posts = get_posts(
		array(
			'post_type'      => 'takim',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_key'       => 'bu_sezon_ligde', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- En fazla ~20 kulüp.
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return array_values( array_filter( array_map( 'superlig_get_team', $posts ) ) );
}

/**
 * Puan durumu tablosu (aktif sezon). Canlı veri yoksa boş dizi.
 *
 * @return array<int,array<string,mixed>>
 */
function superlig_get_standings(): array {
	global $wpdb;
	$table = $wpdb->prefix . 'sl_standings';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Özel tablo; sonuç REST katmanında önbelleklenir.
	$rows = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE season = %s ORDER BY rank_no ASC", superlig_active_season() ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tablo adı sabit.
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Tek takımın puan durumu satırı.
 *
 * @param string $api_team_id Sağlayıcı takım kimliği.
 * @return array<string,mixed>|null
 */
function superlig_get_team_standing( string $api_team_id ): ?array {
	static $by_team = null;
	if ( '' === $api_team_id ) {
		return null;
	}
	if ( null === $by_team ) {
		$by_team = array();
		foreach ( superlig_get_standings() as $row ) {
			$by_team[ $row['team_id'] ] = $row;
		}
	}
	return $by_team[ $api_team_id ] ?? null;
}

/**
 * Canlı veri bloklarının "Kaynak · Son güncelleme" bilgisi.
 *
 * @return array{kaynak:string,son_guncelleme:?string}
 */
function superlig_data_meta(): array {
	$log = get_option( 'sl_sync_log', array() );
	return array(
		'kaynak'         => (string) ( $log['provider_label'] ?? '' ),
		'son_guncelleme' => isset( $log['last_success'] ) ? (string) $log['last_success'] : null,
	);
}
