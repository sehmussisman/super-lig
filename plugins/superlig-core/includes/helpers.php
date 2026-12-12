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
		'api_id'        => (string) get_post_meta( $id, 'api_team_id', true ),
		'logo'          => superlig_team_logo( $id ),
		'baskan'        => (string) get_post_meta( $id, 'baskan', true ),
		'tarihce'       => (string) get_post_meta( $id, 'tarihce', true ),
		'tarihce_kaynak' => superlig_source_meta( (string) get_post_meta( $id, 'tarihce_kaynak', true ) ),
		'td_kaynak'     => superlig_source_meta( (string) get_post_meta( $id, 'teknik_direktor_kaynak', true ) ),
		'kupa_yillari'  => array(
			'lig'        => array_filter( explode( ',', (string) get_post_meta( $id, 'lig_sampiyonlugu_yillari', true ) ) ),
			'kupa'       => array_filter( explode( ',', (string) get_post_meta( $id, 'kupa_sampiyonlugu_yillari', true ) ) ),
			'super_kupa' => array_filter( explode( ',', (string) get_post_meta( $id, 'super_kupa_yillari', true ) ) ),
		),
		'kupa_kaynak'   => array(
			'lig'        => superlig_source_meta( (string) get_post_meta( $id, 'lig_sampiyonlugu_kaynak', true ) ),
			'kupa'       => superlig_source_meta( (string) get_post_meta( $id, 'kupa_sampiyonlugu_kaynak', true ) ),
			'super_kupa' => superlig_source_meta( (string) get_post_meta( $id, 'super_kupa_kaynak', true ) ),
		),
		'sira'          => isset( $standing['rank_no'] ) ? (int) $standing['rank_no'] : null,
		'puan'          => isset( $standing['points'] ) ? (int) $standing['points'] : null,
		'oynanan'       => isset( $standing['played'] ) ? (int) $standing['played'] : null,
		'averaj'        => isset( $standing['gf'] ) ? (int) $standing['gf'] - (int) $standing['ga'] : null,
		'bolge'         => (string) ( $standing['note'] ?? '' ),
		'form'          => superlig_get_form( (string) get_post_meta( $id, 'api_team_id', true ) ),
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
		$wpdb->prepare( "SELECT * FROM {$table} WHERE provider = %s AND season = %s ORDER BY rank_no ASC", superlig_provider_id(), superlig_active_season() ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Tablo adı sabit.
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

/**
 * Etkin sağlayıcının kimliği (tablolardaki provider sütunu).
 *
 * @return string
 */
function superlig_provider_id(): string {
	return class_exists( 'Superlig_Sync' ) ? Superlig_Sync::provider()->id() : 'espn';
}

/**
 * Sağlayıcı takım kimliği → kulüp görünüm verisi (sadece eşleşmiş kulüpler).
 *
 * @return array<string,array<string,mixed>>
 */
function superlig_team_index(): array {
	static $index = null;
	if ( null !== $index ) {
		return $index;
	}
	$index = array();
	$posts = get_posts(
		array(
			'post_type'      => 'takim',
			'post_status'    => 'publish',
			'posts_per_page' => 100,
			'meta_key'       => 'api_team_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_compare'   => 'EXISTS',
		)
	);
	foreach ( $posts as $p ) {
		$api = (string) get_post_meta( $p->ID, 'api_team_id', true );
		if ( '' === $api ) {
			continue;
		}
		$c1            = sanitize_hex_color( (string) get_post_meta( $p->ID, 'renk_1', true ) );
		$c2            = sanitize_hex_color( (string) get_post_meta( $p->ID, 'renk_2', true ) );
		$c1            = $c1 ? $c1 : '#334155';
		$c2            = $c2 ? $c2 : '#E2E8F0';
		$code          = (string) get_post_meta( $p->ID, 'kisa_ad', true );
		$index[ $api ] = array(
			'id'      => $p->ID,
			'ad'      => get_the_title( $p ),
			'kisa_ad' => '' !== $code ? $code : mb_strtoupper( mb_substr( get_the_title( $p ), 0, 3 ) ),
			'url'     => get_permalink( $p ),
			'renk_1'  => $c1,
			'renk_2'  => $c2,
			'metin_1' => superlig_text_on( $c1 ),
			'vurgu'   => superlig_club_accent( $c1, $c2 ),
			'logo'    => superlig_team_logo( $p->ID ),
		);
	}
	return $index;
}

/**
 * Maçlar (aktif sezon). Filtre: takım, durum (bitti/planli), sıra ve limit.
 *
 * @param string $team_id  Sağlayıcı takım kimliği ('' = hepsi).
 * @param string $which    'played' | 'upcoming' | 'all'.
 * @param int    $limit    En fazla kaç maç (0 = sınırsız).
 * @return array<int,array<string,mixed>>
 */
function superlig_get_fixtures( string $team_id = '', string $which = 'all', int $limit = 0 ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'sl_fixtures';
	$where = $wpdb->prepare( 'provider = %s AND season = %s', superlig_provider_id(), superlig_active_season() );
	if ( '' !== $team_id ) {
		$where .= $wpdb->prepare( ' AND (home_id = %s OR away_id = %s)', $team_id, $team_id );
	}
	if ( 'played' === $which ) {
		$where .= " AND status = 'bitti'";
		$order  = 'kickoff_utc DESC';
	} elseif ( 'upcoming' === $which ) {
		$where .= " AND status IN ('planli','canli','ertelendi')";
		$order  = 'kickoff_utc ASC';
	} else {
		$order = 'kickoff_utc ASC';
	}
	$sql = "SELECT * FROM {$table} WHERE {$where} ORDER BY {$order}" . ( $limit > 0 ? $wpdb->prepare( ' LIMIT %d', $limit ) : '' );
	$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Parçalar yukarıda hazırlandı.
	$idx  = superlig_team_index();
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[] = array(
			'id'          => $r['fixture_id'],
			'tarih_utc'   => $r['kickoff_utc'],
			'tarih'       => wp_date( 'j M · H:i', strtotime( $r['kickoff_utc'] . ' UTC' ) ),
			'gun'         => wp_date( 'j M', strtotime( $r['kickoff_utc'] . ' UTC' ) ),
			'ev'          => $idx[ $r['home_id'] ] ?? array( 'ad' => $r['home_id'], 'kisa_ad' => '?', 'url' => '', 'renk_1' => '#334155', 'renk_2' => '#E2E8F0', 'metin_1' => '#FFFFFF' ),
			'dep'         => $idx[ $r['away_id'] ] ?? array( 'ad' => $r['away_id'], 'kisa_ad' => '?', 'url' => '', 'renk_1' => '#334155', 'renk_2' => '#E2E8F0', 'metin_1' => '#FFFFFF' ),
			'ev_id'       => $r['home_id'],
			'dep_id'      => $r['away_id'],
			'ev_gol'      => null === $r['home_goals'] ? null : (int) $r['home_goals'],
			'dep_gol'     => null === $r['away_goals'] ? null : (int) $r['away_goals'],
			'durum'       => $r['status'],
			'stadyum'     => $r['venue'],
		);
	}
	return $out;
}

/**
 * Bir maçın sonucu, verilen takım açısından: G (galibiyet), B (beraberlik), M (mağlubiyet).
 *
 * @param array<string,mixed> $f       Maç.
 * @param string              $team_id Takım.
 * @return string
 */
function superlig_result_for( array $f, string $team_id ): string {
	$mine   = $f['ev_id'] === $team_id ? $f['ev_gol'] : $f['dep_gol'];
	$theirs = $f['ev_id'] === $team_id ? $f['dep_gol'] : $f['ev_gol'];
	if ( null === $mine || null === $theirs ) {
		return '';
	}
	return $mine > $theirs ? 'G' : ( $mine === $theirs ? 'B' : 'M' );
}

/**
 * Son 5 maç formu, eskiden yeniye (ör. "GGBMG").
 *
 * @param string $team_id Sağlayıcı takım kimliği.
 * @return string
 */
function superlig_get_form( string $team_id ): string {
	if ( '' === $team_id ) {
		return '';
	}
	$last = array_reverse( superlig_get_fixtures( $team_id, 'played', 5 ) );
	return implode( '', array_map( static fn( $f ) => superlig_result_for( $f, $team_id ), $last ) );
}

/**
 * Puan durumu görünümü: kulüp bilgisi, form ve bölge ile birleştirilmiş.
 *
 * @return array<int,array<string,mixed>>
 */
function superlig_get_standings_view(): array {
	$idx = superlig_team_index();
	$out = array();
	foreach ( superlig_get_standings() as $r ) {
		$club  = $idx[ $r['team_id'] ] ?? null;
		$out[] = array(
			'sira'    => (int) $r['rank_no'],
			'kulup'   => $club,
			'ad'      => $club ? $club['ad'] : $r['team_id'],
			'o'       => (int) $r['played'],
			'g'       => (int) $r['win'],
			'b'       => (int) $r['draw'],
			'm'       => (int) $r['loss'],
			'ag'      => (int) $r['gf'],
			'yg'      => (int) $r['ga'],
			'av'      => (int) $r['gf'] - (int) $r['ga'],
			'puan'    => (int) $r['points'],
			'form'    => superlig_get_form( (string) $r['team_id'] ),
			'bolge'   => (string) $r['note'],
			'bolge_r' => (string) $r['note_color'],
		);
	}
	return $out;
}

/**
 * Sezon boyunca hafta hafta toplam puan (grafik için).
 *
 * @param string $team_id Takım.
 * @return array<int,array{hafta:int,puan:int,sonuc:string,rakip:string}>
 */
function superlig_get_points_series( string $team_id ): array {
	$series = array();
	$total  = 0;
	$week   = 0;
	foreach ( array_reverse( superlig_get_fixtures( $team_id, 'played' ) ) as $f ) {
		$res      = superlig_result_for( $f, $team_id );
		$total   += 'G' === $res ? 3 : ( 'B' === $res ? 1 : 0 );
		$series[] = array(
			'hafta' => ++$week,
			'puan'  => $total,
			'sonuc' => $res,
			'rakip' => $f['ev_id'] === $team_id ? $f['dep']['ad'] : $f['ev']['ad'],
		);
	}
	return $series;
}

/**
 * Kadro (aktif sezon, takımda olanlar), mevkiye ve numaraya göre.
 *
 * @param string $team_id Takım.
 * @return array<int,array<string,mixed>>
 */
function superlig_get_squad( string $team_id ): array {
	global $wpdb;
	if ( '' === $team_id ) {
		return array();
	}
	$table = $wpdb->prefix . 'sl_players';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE provider = %s AND team_id = %s AND season = %s AND left_team = 0 ORDER BY FIELD(position,'K','D','O','F',''), number IS NULL, number ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			superlig_provider_id(),
			$team_id,
			superlig_active_season()
		),
		ARRAY_A
	);
	return is_array( $rows ) ? $rows : array();
}

/**
 * Ligin en golcüleri.
 *
 * @param int $limit Kaç oyuncu.
 * @return array<int,array<string,mixed>>
 */
function superlig_get_top_scorers( int $limit = 5 ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'sl_players';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT name, team_id, goals, assists, apps FROM {$table} WHERE provider = %s AND season = %s AND goals > 0 ORDER BY goals DESC, assists DESC, apps ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			superlig_provider_id(),
			superlig_active_season(),
			$limit
		),
		ARRAY_A
	);
	$idx  = superlig_team_index();
	$rows = is_array( $rows ) ? $rows : array();
	foreach ( $rows as $i => $r ) {
		$rows[ $i ]['kulup'] = $idx[ $r['team_id'] ] ?? null;
	}
	return $rows;
}

/**
 * Ligde oynanan hafta sayısı (puan durumundaki en yüksek "oynanan").
 *
 * @return int
 */
function superlig_current_week(): int {
	$played = array_map( static fn( $r ) => (int) $r['played'], superlig_get_standings() );
	return $played ? max( $played ) : 0;
}

/**
 * Lig genelindeki maçlar, tekrar etmeden (her maç iki takımın listesinde de vardır).
 *
 * @param string $which 'played' | 'upcoming'.
 * @param int    $limit Kaç maç.
 * @return array<int,array<string,mixed>>
 */
function superlig_unique_fixtures( string $which, int $limit ): array {
	$seen = array();
	$out  = array();
	foreach ( superlig_get_fixtures( '', $which, $limit ) as $f ) {
		if ( isset( $seen[ $f['id'] ] ) ) {
			continue;
		}
		$seen[ $f['id'] ] = true;
		$out[]            = $f;
	}
	return $out;
}


/**
 * Kulüp armasının yerel adresi ("Armaları göster" açıksa ve dosya varsa), yoksa ''.
 *
 * @param int $post_id Kulüp.
 * @return string
 */
function superlig_team_logo( int $post_id ): string {
	if ( '1' !== (string) get_option( 'superlig_show_crests', '0' ) ) {
		return '';
	}
	$up   = wp_upload_dir();
	$file = trailingslashit( $up['basedir'] ) . 'superlig/logos/' . $post_id . '.png';
	if ( ! file_exists( $file ) ) {
		return '';
	}
	return add_query_arg( 'v', absint( get_post_meta( $post_id, 'arma_surum', true ) ), trailingslashit( $up['baseurl'] ) . 'superlig/logos/' . $post_id . '.png' );
}

/**
 * "adres|tarih" biçimindeki kaynak metasını çözer.
 *
 * @param string $raw Ham değer.
 * @return array{url:string,tarih:string}|null
 */
function superlig_source_meta( string $raw ): ?array {
	if ( '' === $raw ) {
		return null;
	}
	[ $url, $date ] = array_pad( explode( '|', $raw, 2 ), 2, '' );
	$url            = esc_url_raw( $url, array( 'https' ) );
	return '' === $url ? null : array(
		'url'   => $url,
		'tarih' => $date,
	);
}

/**
 * Ligin asist liderleri.
 *
 * @param int $limit Kaç oyuncu.
 * @return array<int,array<string,mixed>>
 */
function superlig_get_top_assists( int $limit = 5 ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'sl_players';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT name, team_id, goals, assists, apps FROM {$table} WHERE provider = %s AND season = %s AND left_team = 0 AND assists > 0 ORDER BY assists DESC, goals DESC, apps ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			superlig_provider_id(),
			superlig_active_season(),
			$limit
		),
		ARRAY_A
	);
	$idx  = superlig_team_index();
	$rows = is_array( $rows ) ? $rows : array();
	foreach ( $rows as $i => $r ) {
		$rows[ $i ]['kulup'] = $idx[ $r['team_id'] ] ?? null;
	}
	return $rows;
}

/**
 * Ligin disiplin tablosu (en çok kart).
 *
 * @param int $limit Kaç oyuncu.
 * @return array<int,array<string,mixed>>
 */
function superlig_get_top_cards( int $limit = 5 ): array {
	global $wpdb;
	$table = $wpdb->prefix . 'sl_players';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT name, team_id, yellow, red, apps FROM {$table} WHERE provider = %s AND season = %s AND left_team = 0 AND (yellow + red) > 0 ORDER BY (yellow + red * 2) DESC, red DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			superlig_provider_id(),
			superlig_active_season(),
			$limit
		),
		ARRAY_A
	);
	$idx  = superlig_team_index();
	$rows = is_array( $rows ) ? $rows : array();
	foreach ( $rows as $i => $r ) {
		$rows[ $i ]['kulup'] = $idx[ $r['team_id'] ] ?? null;
	}
	return $rows;
}

/**
 * Kulübün transferleri (aktif sezon): gelenler ve gidenler.
 *
 * @param string $team_id Sağlayıcı takım kimliği.
 * @return array{gelen:array<int,array<string,mixed>>,giden:array<int,array<string,mixed>>,kaynak:string,kaynaklar:string[]}
 */
function superlig_get_transfers( string $team_id ): array {
	global $wpdb;
	$out = array(
		'gelen'  => array(),
		'giden'  => array(),
		'kaynak' => '',
		'kaynaklar' => array(),
		'kadro_fark' => '',
	);
	if ( '' === $team_id ) {
		return $out;
	}
	$table = $wpdb->prefix . 'sl_transfers';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT * FROM {$table} WHERE season = %s AND (team_in = %s OR team_out = %s) ORDER BY fee IS NULL, fee DESC, transfer_date DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			superlig_active_season(),
			$team_id,
			$team_id
		),
		ARRAY_A
	);
	foreach ( (array) $rows as $r ) {
		$out[ $r['team_in'] === $team_id ? 'gelen' : 'giden' ][] = $r;
		// Kadro karşılaştırması satırlarının kaynağı oyuncunun kendi maddesidir: satırda gösterilir, blok atfına girmez.
		if ( '' !== (string) $r['fee_source'] && 'wikipedia_kadro' !== $r['provider'] ) {
			$out['kaynaklar'][ $r['fee_source'] ] = true;
		}
		if ( 'wikipedia_kadro' === $r['provider'] ) {
			$out['kadro_fark'] = (string) ( ( (array) get_option( 'sl_wiki_squad_diffs', array() ) )[ $team_id ] ?? '' );
		}
	}
	// Birden çok kaynak olabilir (Türkçe + İngilizce Wikipedia); 'kaynak' geriye dönük uyumluluk için ilki.
	$out['kaynaklar'] = array_keys( $out['kaynaklar'] );
	$out['kaynak']    = (string) ( $out['kaynaklar'][0] ?? '' );
	return $out;
}

/**
 * Transfer türü etiketi.
 *
 * @param array<string,mixed> $t Transfer satırı.
 * @return string
 */
function superlig_transfer_label( array $t ): string {
	$labels = array(
		'bedelsiz'      => __( 'Bedelsiz', 'superlig' ),
		'kiralik'       => __( 'Kiralık', 'superlig' ),
		'kiralik_donus' => __( 'Kiralıktan dönüş', 'superlig' ),
		'aciklanmadi'   => __( 'Bedel açıklanmadı', 'superlig' ),
	);
	if ( null !== $t['fee'] && (float) $t['fee'] > 0 ) {
		$v   = (float) $t['fee'];
		$fee = $v >= 1000000
			? '€' . number_format_i18n( $v / 1000000, $v < 10000000 ? 2 : 1 ) . ' mn'
			: '€' . number_format_i18n( round( $v / 1000 ) ) . ' bin';
		return 'kiralik' === $t['type'] ? $fee . ' · ' . __( 'kiralık', 'superlig' ) : $fee;
	}
	return $labels[ $t['type'] ] ?? ( '' !== $t['fee_text'] ? $t['fee_text'] : '—' );
}

/**
 * Takım oyuncularının profilleri (Wikidata): player_id → profil (yerel fotoğraf adresiyle).
 *
 * @param string $team_id Sağlayıcı takım kimliği.
 * @return array<string,array<string,mixed>>
 */
function superlig_get_player_profiles( string $team_id ): array {
	global $wpdb;
	if ( '' === $team_id ) {
		return array();
	}
	$pp = $wpdb->prefix . 'sl_player_profiles';
	$pl = $wpdb->prefix . 'sl_players';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT pp.* FROM {$pp} pp INNER JOIN {$pl} p ON p.provider = pp.provider AND p.player_id = pp.player_id WHERE p.provider = %s AND p.team_id = %s AND p.season = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			superlig_provider_id(),
			$team_id,
			superlig_active_season()
		),
		ARRAY_A
	);
	$up  = wp_upload_dir();
	$out = array();
	foreach ( (array) $rows as $r ) {
		$file  = '' !== $r['photo'] ? trailingslashit( $up['basedir'] ) . 'superlig/oyuncular/' . basename( $r['photo'] ) : '';
		$out[ $r['player_id'] ] = array(
			'qid'         => $r['qid'],
			'tm'          => preg_match( '/^\d{1,12}$/', (string) ( $r['tm_id'] ?? '' ) ) ? 'https://www.transfermarkt.com.tr/-/marktwertverlauf/spieler/' . $r['tm_id'] : '',
			'dogum'       => $r['birth_date'],
			'foto'        => $file && file_exists( $file ) ? trailingslashit( $up['baseurl'] ) . 'superlig/oyuncular/' . rawurlencode( basename( $r['photo'] ) ) : '',
			'foto_kredi'  => $r['photo_credit'],
			'foto_lisans' => $r['photo_license'],
			'lisans_url'  => $r['photo_license_url'],
			'foto_sayfa'  => $r['photo_page'],
			'kariyer'     => json_decode( (string) $r['career'], true ) ?: array(),
			'bilgi'       => json_decode( (string) ( $r['details'] ?? '' ), true ) ?: null,
		);
	}
	return $out;
}
