<?php
/**
 * Panel: Ayarlar → Süper Lig Atlası (durum, "Şimdi senkronize et", takım eşleştirme).
 *
 * @package Superlig_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Yönetim ekranı.
 */
class Superlig_Admin {

	const SLUG = 'superlig-atlasi';

	/**
	 * Kancalar.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_superlig_sync', array( __CLASS__, 'handle_sync' ) );
		add_action( 'admin_post_superlig_match', array( __CLASS__, 'handle_match' ) );
		add_action( 'admin_post_superlig_wiki', array( __CLASS__, 'handle_wiki' ) );
		add_action( 'admin_post_superlig_crests', array( __CLASS__, 'handle_crests' ) );
		add_action( 'admin_post_superlig_players', array( __CLASS__, 'handle_players' ) );
	}

	/**
	 * Menü.
	 *
	 * @return void
	 */
	public static function menu(): void {
		add_options_page( __( 'Süper Lig Atlası', 'superlig' ), __( 'Süper Lig Atlası', 'superlig' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * "Şimdi senkronize et".
	 *
	 * @return void
	 */
	public static function handle_sync(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Yetkiniz yok.', 'superlig' ), 403 );
		}
		check_admin_referer( 'superlig_sync' );
		$result = Superlig_Sync::run();
		set_transient( 'superlig_admin_notice', $result, 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * "Wikipedia verisini güncelle".
	 *
	 * @return void
	 */
	public static function handle_wiki(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Yetkiniz yok.', 'superlig' ), 403 );
		}
		check_admin_referer( 'superlig_wiki' );
		set_transient( 'superlig_admin_notice', Superlig_Wiki::run(), 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * "Oyuncu profillerini güncelle".
	 *
	 * @return void
	 */
	public static function handle_players(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Yetkiniz yok.', 'superlig' ), 403 );
		}
		check_admin_referer( 'superlig_players' );
		// Uzun iş (birkaç dakika): sayfa beklemesin, arka planda (WP-Cron) çalışsın.
		if ( ! wp_next_scheduled( 'superlig_players_once' ) ) {
			wp_schedule_single_event( time(), 'superlig_players_once' );
		}
		set_transient(
			'superlig_admin_notice',
			array(
				'ok'      => true,
				'message' => __( 'Oyuncu profilleri arka planda güncelleniyor; birkaç dakika sonra bu sayfayı yenileyin.', 'superlig' ),
			),
			60
		);
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * "Armaları göster" ayarı.
	 *
	 * @return void
	 */
	public static function handle_crests(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Yetkiniz yok.', 'superlig' ), 403 );
		}
		check_admin_referer( 'superlig_crests' );
		update_option( 'superlig_show_crests', empty( $_POST['goster'] ) ? '0' : '1' );
		Superlig_REST::flush_cache();
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Eşleştirmeyi kaydet (yönetici onayı).
	 *
	 * @return void
	 */
	public static function handle_match(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Yetkiniz yok.', 'superlig' ), 403 );
		}
		check_admin_referer( 'superlig_match' );
		$valid = array_column( (array) ( Superlig_Sync::log()['teams'] ?? array() ), 'id' );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Aşağıda tek tek temizleniyor.
		$input = isset( $_POST['eslesme'] ) && is_array( $_POST['eslesme'] ) ? wp_unslash( $_POST['eslesme'] ) : array();
		foreach ( $input as $post_id => $api_id ) {
			$post_id = absint( $post_id );
			$api_id  = sanitize_text_field( (string) $api_id );
			if ( ! $post_id || 'takim' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			if ( '' === $api_id ) {
				delete_post_meta( $post_id, 'api_team_id' );
			} elseif ( in_array( $api_id, $valid, true ) ) {
				update_post_meta( $post_id, 'api_team_id', $api_id );
			}
		}
		Superlig_REST::flush_cache();
		set_transient( 'superlig_admin_notice', array( 'ok' => true, 'message' => __( 'Eşleştirme kaydedildi.', 'superlig' ) ), 60 );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '#eslestirme' ) );
		exit;
	}

	/**
	 * Ekran.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$log    = Superlig_Sync::log();
		$notice = get_transient( 'superlig_admin_notice' );
		delete_transient( 'superlig_admin_notice' );
		$fmt = static fn( $ts ) => $ts ? wp_date( 'j F Y H:i', is_numeric( $ts ) ? (int) $ts : strtotime( (string) $ts ) ) : '—';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Süper Lig Atlası', 'superlig' ); ?></h1>

			<?php if ( is_array( $notice ) ) : ?>
				<div class="notice notice-<?php echo $notice['ok'] ? 'success' : 'error'; ?> is-dismissible"><p><?php echo esc_html( $notice['message'] ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Senkronizasyon durumu', 'superlig' ); ?></h2>
			<table class="widefat striped" style="max-width:720px">
				<tbody>
					<tr><th scope="row"><?php esc_html_e( 'Veri sağlayıcı', 'superlig' ); ?></th><td><?php echo esc_html( Superlig_Sync::provider()->label() ); ?> <em><?php esc_html_e( '(anahtarsız, herkese açık uçlar)', 'superlig' ); ?></em></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Aktif sezon', 'superlig' ); ?></th><td><?php echo esc_html( superlig_active_season() ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Son başarılı senkronizasyon', 'superlig' ); ?></th><td><?php echo esc_html( $fmt( $log['last_success'] ?? null ) ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Puan durumu', 'superlig' ); ?></th><td><?php echo esc_html( $fmt( $log['standings_at'] ?? null ) ); ?> <?php esc_html_e( '(saatte bir)', 'superlig' ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Fikstür ve sonuçlar', 'superlig' ); ?></th><td><?php echo esc_html( $fmt( $log['fixtures_at'] ?? null ) ); ?> <?php esc_html_e( '(3 saatte bir)', 'superlig' ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Kadro ve istatistik', 'superlig' ); ?></th><td><?php echo esc_html( $fmt( $log['squads_at'] ?? null ) ); ?> <?php esc_html_e( '(günde bir)', 'superlig' ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Sonraki otomatik çalışma', 'superlig' ); ?></th><td><?php echo esc_html( $fmt( wp_next_scheduled( Superlig_Sync::HOOK ) ) ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Son hata', 'superlig' ); ?></th><td>
						<?php
						$err = $log['last_error'] ?? null;
						echo esc_html( $err ? sprintf( '%s · HTTP %d · %s · %s', $err['endpoint'], $err['code'], $err['reason'], $fmt( $err['time'] ) ) : '—' );
						?>
					</td></tr>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:16px">
				<?php wp_nonce_field( 'superlig_sync' ); ?>
				<input type="hidden" name="action" value="superlig_sync">
				<?php submit_button( __( 'Şimdi senkronize et', 'superlig' ), 'primary', 'submit', false ); ?>
				<p class="description"><?php esc_html_e( 'Puan durumu, tüm takımların maçları ve kadroları çekilir (~55 istek, 20–60 sn sürebilir).', 'superlig' ); ?></p>
			</form>

			<h2><?php esc_html_e( 'Wikipedia verisi', 'superlig' ); ?></h2>
			<?php $wlog = (array) get_option( 'sl_wiki_log', array() ); ?>
			<p><?php echo esc_html( sprintf( /* translators: %s: tarih */ __( 'Teknik direktör, başkan, tarihçe özeti, kupa sayıları ve sezon transferleri. Son başarılı: %s', 'superlig' ), isset( $wlog['last_success'] ) ? $fmt( strtotime( $wlog['last_success'] ) ) : '—' ) ); ?></p>
			<?php if ( ! empty( $wlog['errors'] ) ) : ?>
				<p><?php echo esc_html( implode( ' · ', (array) $wlog['errors'] ) ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'superlig_wiki' ); ?>
				<input type="hidden" name="action" value="superlig_wiki">
				<?php submit_button( __( 'Wikipedia verisini güncelle', 'superlig' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Oyuncu profilleri', 'superlig' ); ?></h2>
			<?php $plog = (array) get_option( 'sl_players_log', array() ); ?>
			<p><?php echo esc_html( sprintf( /* translators: 1: eşleşen 2: toplam 3: fotoğraf 4: tarih */ __( 'Wikidata: %1$d/%2$d oyuncu eşleşti, %3$d serbest lisanslı fotoğraf. Son çalışma: %4$s', 'superlig' ), (int) ( $plog['matched'] ?? 0 ), (int) ( $plog['total'] ?? 0 ), (int) ( $plog['photos'] ?? 0 ), isset( $plog['last_run'] ) ? $fmt( strtotime( $plog['last_run'] ) ) : '—' ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'superlig_players' ); ?>
				<input type="hidden" name="action" value="superlig_players">
				<?php submit_button( __( 'Oyuncu profillerini güncelle (birkaç dakika sürer)', 'superlig' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Armalar', 'superlig' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'superlig_crests' ); ?>
				<input type="hidden" name="action" value="superlig_crests">
				<label><input type="checkbox" name="goster" value="1" <?php checked( '1', get_option( 'superlig_show_crests', '0' ) ); ?>> <?php esc_html_e( 'Kulüp armalarını göster (yerel önbellekten; kapalıyken renkli monogram)', 'superlig' ); ?></label>
				<?php submit_button( __( 'Kaydet', 'superlig' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2 id="eslestirme"><?php esc_html_e( 'Takım eşleştirme', 'superlig' ); ?></h2>
			<p><?php esc_html_e( 'Her kulübü sağlayıcıdaki takımla eşleştirin. Boş olanlarda önerilen takım seçili gelir; "Kaydet"e basmadan hiçbir şey kaydedilmez.', 'superlig' ); ?></p>
			<?php
			$teams = (array) ( $log['teams'] ?? array() );
			if ( empty( $teams ) ) :
				echo '<p><em>' . esc_html__( 'Önce bir kez senkronize edin; takım listesi oradan gelir.', 'superlig' ) . '</em></p>';
			else :
				$clubs = get_posts(
					array(
						'post_type'      => 'takim',
						'posts_per_page' => 100,
						'orderby'        => 'title',
						'order'          => 'ASC',
					)
				);
				$used  = array();
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'superlig_match' ); ?>
					<input type="hidden" name="action" value="superlig_match">
					<table class="widefat striped" style="max-width:720px">
						<thead><tr><th scope="col"><?php esc_html_e( 'Kulüp (site)', 'superlig' ); ?></th><th scope="col"><?php esc_html_e( 'Sağlayıcı takımı', 'superlig' ); ?></th><th scope="col"><?php esc_html_e( 'Durum', 'superlig' ); ?></th></tr></thead>
						<tbody>
						<?php
						foreach ( $clubs as $club ) :
							$current   = (string) get_post_meta( $club->ID, 'api_team_id', true );
							$suggested = '' === $current ? Superlig_Sync::suggest( $club->post_title, $teams ) : '';
							$selected  = '' !== $current ? $current : $suggested;
							$used[]    = $selected;
							?>
							<tr>
								<td><?php echo esc_html( $club->post_title ); ?></td>
								<td>
									<select name="eslesme[<?php echo (int) $club->ID; ?>]">
										<option value="">—</option>
										<?php foreach ( $teams as $t ) : ?>
											<option value="<?php echo esc_attr( $t['id'] ); ?>" <?php selected( $selected, $t['id'] ); ?>><?php echo esc_html( $t['name'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
								<td><?php echo '' !== $current ? esc_html__( 'Eşleşmiş', 'superlig' ) : ( $suggested ? '<strong>' . esc_html__( 'Öneri — onay bekliyor', 'superlig' ) . '</strong>' : esc_html__( 'Eşleşmedi', 'superlig' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Eşleştirmeyi kaydet', 'superlig' ) ); ?>
				</form>
				<?php
				$orphans = array_filter( $teams, static fn( $t ) => ! in_array( $t['id'], $used, true ) );
				if ( $orphans ) :
					?>
					<h3><?php esc_html_e( 'Sitede karşılığı olmayan sağlayıcı takımları', 'superlig' ); ?></h3>
					<ul>
						<?php foreach ( $orphans as $t ) : ?>
							<li><?php echo esc_html( $t['name'] ); ?></li>
						<?php endforeach; ?>
					</ul>
					<?php
				endif;
			endif;
			?>
		</div>
		<?php
	}
}
