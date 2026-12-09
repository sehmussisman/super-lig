<?php
/**
 * WP-CLI komutları: wp superlig ...
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Süper Lig Atlası komutları.
 */
class Superlig_CLI {

	/**
	 * İlleri ve data/kulupler.json içindeki kulüp + stadyumları içe aktarır.
	 *
	 * Wikidata kimliğine göre eşleştirir: tekrar çalıştırmak kopya oluşturmaz,
	 * mevcut kaydı günceller. Panelde elle değiştirdiğiniz alanların üzerine
	 * yazmamak için --sadece-yeni kullanın.
	 *
	 * ## OPTIONS
	 *
	 * [--sadece-yeni]
	 * : Sadece olmayan kulüp/stadyumları ekle, mevcutlara dokunma.
	 *
	 * ## EXAMPLES
	 *
	 *     wp superlig ice-aktar
	 *
	 * @subcommand ice-aktar
	 *
	 * @param array<int,string>    $args  Konumsal argümanlar.
	 * @param array<string,string> $assoc Seçenekler.
	 * @return void
	 */
	public function ice_aktar( array $args, array $assoc ): void {
		$only_new = isset( $assoc['sadece-yeni'] );

		$added = Superlig_Post_Types::seed_provinces();
		WP_CLI::log( sprintf( 'İller: %d yeni il eklendi.', $added ) );

		$file = SUPERLIG_PATH . 'data/kulupler.json';
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Yerel dosya.
		if ( ! is_array( $data ) || empty( $data['kulupler'] ) ) {
			WP_CLI::error( 'data/kulupler.json okunamadı.' );
		}

		if ( ! empty( $data['sezon'] ) ) {
			update_option( 'superlig_active_season', sanitize_text_field( $data['sezon'] ) );
		}

		foreach ( $data['kulupler'] as $row ) {
			$s          = $row['stadyum'];
			$stadium_id = $this->upsert(
				'stadyum',
				(string) $s['wikidata'],
				(string) $s['ad'],
				array(
					'kapasite'          => $s['kapasite'],
					'acilis_yili'       => $s['acilis_yili'],
					'lat'               => $s['lat'],
					'lng'               => $s['lng'],
					'koordinat_kaynagi' => $s['koordinat_kaynagi'],
					'kapasite_kaynagi'  => $s['kapasite_kaynagi'],
				),
				Superlig_Meta_Fields::stadium_fields(),
				$only_new
			);
			$term = superlig_get_province_term( (int) $s['plaka'] );
			if ( $stadium_id && $term ) {
				wp_set_object_terms( $stadium_id, array( $term->term_id ), 'il' );
			}

			$this->upsert(
				'takim',
				(string) $row['wikidata'],
				(string) $row['ad'],
				array(
					'kisa_ad'        => $row['kisa_ad'],
					'kurulus_yili'   => $row['kurulus_yili'],
					'renk_1'         => $row['renk_1'],
					'renk_2'         => $row['renk_2'],
					'stadyum_id'     => $stadium_id,
					'bu_sezon_ligde' => '1',
					'kaynak'         => $row['kaynak'],
				),
				Superlig_Meta_Fields::team_fields(),
				$only_new
			);
			WP_CLI::log( sprintf( '✓ %s — %s', $row['ad'], $s['ad'] ) );
		}

		Superlig_REST::flush_cache();
		flush_rewrite_rules( false );
		WP_CLI::success( sprintf( '%d kulüp içe aktarıldı. Verileri yayından önce resmi kaynaklarla doğrulayın.', count( $data['kulupler'] ) ) );
	}

	/**
	 * Wikidata kimliğine göre ekle veya güncelle.
	 *
	 * @param string                                $type     Yazı türü.
	 * @param string                                $qid      Wikidata kimliği.
	 * @param string                                $title    Başlık.
	 * @param array<string,mixed>                   $meta     Meta değerleri.
	 * @param array<string,array{0:string,1:string}> $fields   Alan tanımları (temizlik türü için).
	 * @param bool                                  $only_new Mevcuda dokunma.
	 * @return int Yazı kimliği.
	 */
	private function upsert( string $type, string $qid, string $title, array $meta, array $fields, bool $only_new ): int {
		$existing = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => 'wikidata', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $qid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( $existing && $only_new ) {
			return (int) $existing[0];
		}
		$post_id = $existing ? (int) $existing[0] : wp_insert_post(
			array(
				'post_type'   => $type,
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $title ),
			)
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			WP_CLI::warning( 'Eklenemedi: ' . $title );
			return 0;
		}
		update_post_meta( $post_id, 'wikidata', sanitize_text_field( $qid ) );
		foreach ( $meta as $key => $value ) {
			$clean = Superlig_Meta_Fields::sanitize( $fields[ $key ][1] ?? 'text', $value );
			if ( '' !== $clean ) {
				update_post_meta( $post_id, $key, $clean );
			}
		}
		return (int) $post_id;
	}

	/**
	 * Sağlayıcıdan veriyi şimdi çeker (puan durumu, maçlar, kadrolar).
	 *
	 * ## EXAMPLES
	 *
	 *     wp superlig senkronize
	 *
	 * @param array<int,string>    $args  Argümanlar.
	 * @param array<string,string> $assoc Seçenekler.
	 * @return void
	 */
	public function senkronize( array $args, array $assoc ): void {
		$result = Superlig_Sync::run();
		$result['ok'] ? WP_CLI::success( $result['message'] ) : WP_CLI::error( $result['message'] );
	}

	/**
	 * Takım eşleştirme önerilerini gösterir; --kaydet ile eşleşmemiş kulüplere uygular.
	 *
	 * ## OPTIONS
	 *
	 * [--kaydet]
	 * : Önerileri kaydet (sadece api_team_id'si boş olan kulüplere).
	 *
	 * @param array<int,string>    $args  Argümanlar.
	 * @param array<string,string> $assoc Seçenekler.
	 * @return void
	 */
	public function eslestir( array $args, array $assoc ): void {
		$teams = (array) ( Superlig_Sync::log()['teams'] ?? array() );
		if ( ! $teams ) {
			WP_CLI::error( 'Önce: wp superlig senkronize' );
		}
		$names = array_column( $teams, 'name', 'id' );
		foreach ( get_posts( array( 'post_type' => 'takim', 'posts_per_page' => 100 ) ) as $club ) {
			$current = (string) get_post_meta( $club->ID, 'api_team_id', true );
			$sug     = '' === $current ? Superlig_Sync::suggest( $club->post_title, $teams ) : $current;
			WP_CLI::log( sprintf( '%-20s → %s %s', $club->post_title, $sug ? $names[ $sug ] ?? $sug : '—', '' !== $current ? '(kayıtlı)' : '(öneri)' ) );
			if ( isset( $assoc['kaydet'] ) && '' === $current && $sug ) {
				update_post_meta( $club->ID, 'api_team_id', $sug );
			}
		}
		Superlig_REST::flush_cache();
		if ( isset( $assoc['kaydet'] ) ) {
			WP_CLI::success( 'Öneriler kaydedildi. Panelde Ayarlar → Süper Lig Atlası ekranından kontrol edin.' );
		}
	}

	/**
	 * Wikipedia'dan teknik direktör, başkan, tarihçe, kupalar ve transferleri çeker.
	 *
	 * ## EXAMPLES
	 *
	 *     wp superlig wiki
	 *
	 * @param array<int,string>    $args  Argümanlar.
	 * @param array<string,string> $assoc Seçenekler.
	 * @return void
	 */
	public function wiki( array $args, array $assoc ): void {
		$r = Superlig_Wiki::run();
		$r['ok'] ? WP_CLI::success( $r['message'] ) : WP_CLI::warning( $r['message'] );
	}

	/**
	 * Oyuncu profillerini (fotoğraf, doğum tarihi, kariyer) Wikidata'dan günceller.
	 *
	 * ## EXAMPLES
	 *
	 *     wp superlig oyuncular
	 *
	 * @param array<int,string>    $args  Argümanlar.
	 * @param array<string,string> $assoc Seçenekler.
	 * @return void
	 */
	public function oyuncular( array $args, array $assoc ): void {
		$r = Superlig_Players::run();
		$r['ok'] ? WP_CLI::success( $r['message'] ) : WP_CLI::warning( $r['message'] );
	}
}
