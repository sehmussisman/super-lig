<?php
/**
 * Kulüp ve stadyum meta alanları: kayıt, panel kutuları, güvenli kaydetme.
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Meta alanları.
 */
class Superlig_Meta_Fields {

	/**
	 * Kulüp alanları: anahtar => [etiket, tür].
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function team_fields(): array {
		return array(
			'kisa_ad'           => array( __( 'Kısa ad (monogram, 2–4 harf)', 'superlig' ), 'text' ),
			'kurulus_yili'      => array( __( 'Kuruluş yılı', 'superlig' ), 'year' ),
			'renk_1'            => array( __( 'Birinci renk', 'superlig' ), 'color' ),
			'renk_2'            => array( __( 'İkinci renk', 'superlig' ), 'color' ),
			'stadyum_id'        => array( __( 'Stadyum', 'superlig' ), 'stadium' ),
			'teknik_direktor'   => array( __( 'Teknik direktör', 'superlig' ), 'text' ),
			'lig_sampiyonlugu'  => array( __( 'Lig şampiyonluğu sayısı', 'superlig' ), 'count' ),
			'kupa_sampiyonlugu' => array( __( 'Türkiye Kupası sayısı', 'superlig' ), 'count' ),
			'super_kupa'        => array( __( 'Süper Kupa sayısı', 'superlig' ), 'count' ),
			'api_team_id'       => array( __( 'API takım kimliği', 'superlig' ), 'text' ),
			'bu_sezon_ligde'    => array( __( 'Bu sezon Süper Lig\'de', 'superlig' ), 'bool' ),
			'kaynak'            => array( __( 'Kaynak notu', 'superlig' ), 'text' ),
			'wikidata'          => array( __( 'Wikidata kimliği', 'superlig' ), 'text' ),
		);
	}

	/**
	 * Stadyum alanları.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function stadium_fields(): array {
		return array(
			'kapasite'          => array( __( 'Kapasite', 'superlig' ), 'count' ),
			'acilis_yili'       => array( __( 'Açılış yılı', 'superlig' ), 'year' ),
			'lat'               => array( __( 'Enlem (lat)', 'superlig' ), 'lat' ),
			'lng'               => array( __( 'Boylam (lng)', 'superlig' ), 'lng' ),
			'koordinat_kaynagi' => array( __( 'Koordinat kaynağı', 'superlig' ), 'text' ),
			'kapasite_kaynagi'  => array( __( 'Kapasite kaynağı', 'superlig' ), 'text' ),
			'wikidata'          => array( __( 'Wikidata kimliği', 'superlig' ), 'text' ),
		);
	}

	/**
	 * Kancaları bağlar.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_boxes' ) );
		add_action( 'save_post_takim', array( __CLASS__, 'save_team' ), 10, 2 );
		add_action( 'save_post_stadyum', array( __CLASS__, 'save_stadium' ), 10, 2 );
	}

	/**
	 * Tür bazında temizleme. Geçersiz değer boş string olur.
	 *
	 * @param string $type  Alan türü.
	 * @param mixed  $value Ham değer.
	 * @return string
	 */
	public static function sanitize( string $type, $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		switch ( $type ) {
			case 'color':
				return (string) sanitize_hex_color( $value );
			case 'year':
				$y = absint( $value );
				return ( $y >= 1850 && $y <= 2100 ) ? (string) $y : '';
			case 'count':
			case 'stadium':
				return '' === $value ? '' : (string) absint( $value );
			case 'lat':
				return ( is_numeric( $value ) && abs( (float) $value ) <= 90 ) ? (string) round( (float) $value, 6 ) : '';
			case 'lng':
				return ( is_numeric( $value ) && abs( (float) $value ) <= 180 ) ? (string) round( (float) $value, 6 ) : '';
			case 'bool':
				return $value ? '1' : '0';
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Panel kutularını ekler.
	 *
	 * @return void
	 */
	public static function add_boxes(): void {
		add_meta_box( 'superlig_team', __( 'Kulüp bilgileri', 'superlig' ), array( __CLASS__, 'render_team' ), 'takim', 'normal', 'high' );
		add_meta_box( 'superlig_stadium', __( 'Stadyum bilgileri', 'superlig' ), array( __CLASS__, 'render_stadium' ), 'stadyum', 'normal', 'high' );
	}

	/**
	 * Kulüp kutusu.
	 *
	 * @param WP_Post $post Kulüp.
	 * @return void
	 */
	public static function render_team( WP_Post $post ): void {
		self::render( $post, self::team_fields(), 'superlig_team' );
	}

	/**
	 * Stadyum kutusu.
	 *
	 * @param WP_Post $post Stadyum.
	 * @return void
	 */
	public static function render_stadium( WP_Post $post ): void {
		echo '<p>' . esc_html__( 'Koordinatı OpenStreetMap veya Wikidata\'dan alın; kaynağını yazın. Yapay zekâya ürettirmeyin.', 'superlig' ) . '</p>';
		self::render( $post, self::stadium_fields(), 'superlig_stadium' );
	}

	/**
	 * Ortak form çizici.
	 *
	 * @param WP_Post                               $post   Yazı.
	 * @param array<string,array{0:string,1:string}> $fields Alanlar.
	 * @param string                                $nonce  Nonce eylem adı.
	 * @return void
	 */
	private static function render( WP_Post $post, array $fields, string $nonce ): void {
		wp_nonce_field( $nonce . '_save', $nonce . '_nonce' );
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $fields as $key => $def ) {
			list( $label, $type ) = $def;
			$value                = (string) get_post_meta( $post->ID, $key, true );
			$id                   = 'superlig_' . $key;
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			switch ( $type ) {
				case 'color':
					printf( '<input type="color" id="%1$s" name="superlig[%2$s]" value="%3$s"> <code>%3$s</code>', esc_attr( $id ), esc_attr( $key ), esc_attr( $value ? $value : '#000000' ) );
					break;
				case 'bool':
					printf( '<input type="checkbox" id="%1$s" name="superlig[%2$s]" value="1" %3$s>', esc_attr( $id ), esc_attr( $key ), checked( $value, '1', false ) );
					break;
				case 'stadium':
					$stadiums = get_posts(
						array(
							'post_type'      => 'stadyum',
							'posts_per_page' => 200,
							'orderby'        => 'title',
							'order'          => 'ASC',
						)
					);
					printf( '<select id="%1$s" name="superlig[%2$s]"><option value="">—</option>', esc_attr( $id ), esc_attr( $key ) );
					foreach ( $stadiums as $s ) {
						printf( '<option value="%1$d" %2$s>%3$s</option>', (int) $s->ID, selected( $value, (string) $s->ID, false ), esc_html( get_the_title( $s ) ) );
					}
					echo '</select>';
					break;
				default:
					$input_type = in_array( $type, array( 'count', 'year' ), true ) ? 'number' : 'text';
					printf( '<input type="%1$s" class="regular-text" id="%2$s" name="superlig[%3$s]" value="%4$s">', esc_attr( $input_type ), esc_attr( $id ), esc_attr( $key ), esc_attr( $value ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Kulüp kaydı.
	 *
	 * @param int     $post_id Kimlik.
	 * @param WP_Post $post    Yazı.
	 * @return void
	 */
	public static function save_team( int $post_id, WP_Post $post ): void {
		self::save( $post_id, self::team_fields(), 'superlig_team' );
	}

	/**
	 * Stadyum kaydı.
	 *
	 * @param int     $post_id Kimlik.
	 * @param WP_Post $post    Yazı.
	 * @return void
	 */
	public static function save_stadium( int $post_id, WP_Post $post ): void {
		self::save( $post_id, self::stadium_fields(), 'superlig_stadium' );
	}

	/**
	 * Ortak kaydetme: nonce, yetki, otomatik kayıt kontrolü ve tür bazlı temizlik.
	 *
	 * @param int                                   $post_id Kimlik.
	 * @param array<string,array{0:string,1:string}> $fields  Alanlar.
	 * @param string                                $nonce   Nonce eylem adı.
	 * @return void
	 */
	private static function save( int $post_id, array $fields, string $nonce ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		$nonce_value = isset( $_POST[ $nonce . '_nonce' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $nonce . '_nonce' ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce_value, $nonce . '_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Her alan aşağıda türüne göre temizleniyor.
		$input = isset( $_POST['superlig'] ) && is_array( $_POST['superlig'] ) ? wp_unslash( $_POST['superlig'] ) : array();
		foreach ( $fields as $key => $def ) {
			$clean = self::sanitize( $def[1], $input[ $key ] ?? '' );
			if ( '' === $clean ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $clean );
			}
		}
	}
}
