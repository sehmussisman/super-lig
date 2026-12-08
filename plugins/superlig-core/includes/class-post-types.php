<?php
/**
 * İçerik türleri (takim, stadyum) ve 'il' taksonomisi.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * CPT ve taksonomi kaydı.
 */
class Superlig_Post_Types {

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Kayıt işlemi. Etkinleştirme sırasında da doğrudan çağrılır.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			'takim',
			array(
				'labels'       => array(
					'name'          => __( 'Kulüpler', 'superlig' ),
					'singular_name' => __( 'Kulüp', 'superlig' ),
					'add_new_item'  => __( 'Yeni kulüp ekle', 'superlig' ),
					'edit_item'     => __( 'Kulübü düzenle', 'superlig' ),
					'all_items'     => __( 'Tüm kulüpler', 'superlig' ),
					'search_items'  => __( 'Kulüp ara', 'superlig' ),
					'not_found'     => __( 'Kulüp bulunamadı', 'superlig' ),
				),
				'public'       => true,
				'has_archive'  => true,
				'rewrite'      => array( 'slug' => 'takim' ),
				'menu_icon'    => 'dashicons-shield',
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'show_in_rest' => true,
			)
		);

		register_post_type(
			'stadyum',
			array(
				'labels'       => array(
					'name'          => __( 'Stadyumlar', 'superlig' ),
					'singular_name' => __( 'Stadyum', 'superlig' ),
					'add_new_item'  => __( 'Yeni stadyum ekle', 'superlig' ),
					'edit_item'     => __( 'Stadyumu düzenle', 'superlig' ),
					'all_items'     => __( 'Tüm stadyumlar', 'superlig' ),
				),
				'public'       => true,
				'has_archive'  => true,
				'rewrite'      => array( 'slug' => 'stadyum' ),
				'menu_icon'    => 'dashicons-location',
				'supports'     => array( 'title' ),
				'show_in_rest' => true,
			)
		);

		// Kulübün ili stadyumdan türetilir; bu yüzden taksonomi sadece stadyuma bağlı.
		register_taxonomy(
			'il',
			array( 'stadyum' ),
			array(
				'labels'            => array(
					'name'          => __( 'İller', 'superlig' ),
					'singular_name' => __( 'İl', 'superlig' ),
				),
				'public'            => true,
				'hierarchical'      => true, // Panelde onay kutusu listesi olarak görünsün.
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array( 'slug' => 'il' ),
			)
		);

		register_term_meta(
			'il',
			'plaka',
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
			)
		);
	}

	/**
	 * 81 ili data/iller.json dosyasından okuyup taksonomiye ekler (varsa atlar).
	 *
	 * @return int Eklenen il sayısı.
	 */
	public static function seed_provinces(): int {
		$file = SUPERLIG_PATH . 'data/iller.json';
		if ( ! is_readable( $file ) ) {
			return 0;
		}
		$data  = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Yerel dosya.
		$added = 0;
		foreach ( (array) ( $data['iller'] ?? array() ) as $row ) {
			$plaka = absint( $row['plaka'] ?? 0 );
			$name  = sanitize_text_field( $row['ad'] ?? '' );
			if ( ! $plaka || '' === $name ) {
				continue;
			}
			if ( superlig_get_province_term( $plaka ) ) {
				continue;
			}
			$term = wp_insert_term( $name, 'il', array( 'slug' => sanitize_title( $name ) ) );
			if ( ! is_wp_error( $term ) ) {
				update_term_meta( $term['term_id'], 'plaka', $plaka );
				++$added;
			}
		}
		return $added;
	}
}
