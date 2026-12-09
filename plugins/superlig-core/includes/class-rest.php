<?php
/**
 * REST uçları: /wp-json/superlig/v1/...
 *
 * Uçlar SADECE okur ve SADECE kendi veritabanımızdan okur. Dış API'yi asla tetiklemez.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST katmanı.
 */
class Superlig_REST {

	const NS        = 'superlig/v1';
	const CACHE_TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		// Kulüp veya stadyum değişince önbelleği temizle.
		add_action( 'save_post_takim', array( __CLASS__, 'flush_cache' ) );
		add_action( 'save_post_stadyum', array( __CLASS__, 'flush_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Uç kayıtları.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			self::NS,
			'/harita',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'map' ),
				'permission_callback' => '__return_true', // Herkese açık, salt okunur veri.
			)
		);
		register_rest_route(
			self::NS,
			'/puan-durumu',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'standings' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/takim/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'team' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'id' => array(
						'validate_callback' => static fn( $v ) => is_numeric( $v ) && (int) $v > 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Önbellekli yanıt üretici. Anahtar yalnızca doğrulanmış parametrelerden oluşur.
	 *
	 * @param string   $key      Önbellek anahtarı.
	 * @param callable $producer Veri üretici.
	 * @return WP_REST_Response
	 */
	private static function cached( string $key, callable $producer ): WP_REST_Response {
		$key  = 'superlig_rest_' . $key;
		$data = get_transient( $key );
		if ( false === $data ) {
			$data = $producer();
			if ( null !== $data ) {
				set_transient( $key, $data, self::CACHE_TTL );
				self::remember_key( $key );
			}
		}
		if ( null === $data ) {
			return new WP_REST_Response( array( 'code' => 'bulunamadi', 'message' => __( 'Kayıt bulunamadı.', 'superlig' ) ), 404 );
		}
		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Önbellek anahtarlarını listede tutar (toplu temizlik için).
	 *
	 * @param string $key Anahtar.
	 * @return void
	 */
	private static function remember_key( string $key ): void {
		$keys = (array) get_option( 'superlig_rest_cache_keys', array() );
		if ( ! in_array( $key, $keys, true ) ) {
			$keys[] = $key;
			update_option( 'superlig_rest_cache_keys', $keys, false );
		}
	}

	/**
	 * Tüm REST önbelleğini temizler (kayıt ve senkronizasyon sonrası).
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		foreach ( (array) get_option( 'superlig_rest_cache_keys', array() ) as $key ) {
			delete_transient( $key );
		}
		delete_option( 'superlig_rest_cache_keys' );
	}

	/**
	 * Ortak meta bloğu.
	 *
	 * @return array<string,mixed>
	 */
	private static function meta(): array {
		$m = superlig_data_meta();
		return array(
			'kaynak'         => '' !== $m['kaynak'] ? $m['kaynak'] : null,
			'son_guncelleme' => $m['son_guncelleme'],
			'sezon'          => superlig_active_season(),
			'olusturulma'    => gmdate( 'c' ),
		);
	}

	/**
	 * GET /harita — haritanın ihtiyaç duyduğu her şey tek istekte.
	 *
	 * @return WP_REST_Response
	 */
	public static function map(): WP_REST_Response {
		return self::cached(
			'harita',
			static function () {
				$teams     = superlig_get_teams();
				$provinces = array();
				foreach ( $teams as $t ) {
					$plaka = $t['stadyum']['il_plaka'] ?? 0;
					if ( $plaka ) {
						$provinces[ $plaka ] = array(
							'ad'   => $t['stadyum']['il'],
							'sayi' => ( $provinces[ $plaka ]['sayi'] ?? 0 ) + 1,
						);
					}
				}
				return array(
					'meta'     => self::meta(),
					'kulupler' => $teams,
					'iller'    => (object) $provinces,
					'lig'      => array(
						'hafta'      => superlig_current_week(),
						'puan'       => superlig_get_standings_view(),
						'sonuclar'   => array_slice( superlig_unique_fixtures( 'played', 40 ), 0, 9 ),
						'siradaki'   => array_slice( superlig_unique_fixtures( 'upcoming', 40 ), 0, 9 ),
						'golcular'   => superlig_get_top_scorers( 5 ),
						'asistler'   => superlig_get_top_assists( 5 ),
					),
				);
			}
		);
	}

	/**
	 * GET /puan-durumu.
	 *
	 * @return WP_REST_Response
	 */
	public static function standings(): WP_REST_Response {
		return self::cached(
			'puan_durumu',
			static fn() => array(
				'meta'  => self::meta(),
				'hafta' => superlig_current_week(),
				'tablo' => superlig_get_standings_view(),
			)
		);
	}

	/**
	 * GET /takim/{id}.
	 *
	 * @param WP_REST_Request $request İstek.
	 * @return WP_REST_Response
	 */
	public static function team( WP_REST_Request $request ): WP_REST_Response {
		$id = (int) $request['id'];
		return self::cached(
			'takim_' . $id,
			static function () use ( $id ) {
				$team = superlig_get_team( $id );
				if ( ! $team ) {
					return null;
				}
				return array(
					'meta'     => self::meta(),
					'kulup'    => $team,
					'maclar'   => superlig_get_fixtures( $team['api_id'] ),
					'kadro'    => superlig_get_squad( $team['api_id'] ),
					'grafik'   => superlig_get_points_series( $team['api_id'] ),
					'transfer' => superlig_get_transfers( $team['api_id'] ),
				);
			}
		);
	}
}
