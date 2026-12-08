<?php
/**
 * Ana sayfa: Türkiye haritası + istatistikler + puan durumu özeti + kulüp ızgarası.
 *
 * Haritanın altındaki her şey sunucuda HTML olarak üretilir: JS olmadan da kullanılabilir.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();

$superlig_teams     = superlig_theme_has_core() ? superlig_get_teams() : array();
$superlig_standings = superlig_theme_has_core() ? superlig_get_standings() : array();

// Elle girilen (kaynaklı) veriden türetilen istatistikler.
$superlig_provinces = array();
$superlig_capacity  = 0;
$superlig_oldest    = null;
foreach ( $superlig_teams as $superlig_t ) {
	if ( ! empty( $superlig_t['stadyum']['il_plaka'] ) ) {
		$superlig_provinces[ $superlig_t['stadyum']['il_plaka'] ] = true;
	}
	$superlig_capacity += (int) ( $superlig_t['stadyum']['kapasite'] ?? 0 );
	if ( $superlig_t['kurulus_yili'] && ( null === $superlig_oldest || $superlig_t['kurulus_yili'] < $superlig_oldest['kurulus_yili'] ) ) {
		$superlig_oldest = $superlig_t;
	}
}
$superlig_leader = $superlig_standings[0] ?? null;
?>

<main id="icerik">
	<section class="hero container" aria-labelledby="hero-baslik">
		<span class="eyebrow"><?php echo esc_html( sprintf( /* translators: %s: sezon */ __( '%s Sezonu', 'superlig' ), superlig_theme_has_core() ? superlig_active_season() : '' ) ); ?></span>
		<h1 id="hero-baslik" class="hero__title"><?php esc_html_e( 'Türkiye\'nin futbol haritası', 'superlig' ); ?></h1>
		<p class="hero__lead"><?php esc_html_e( 'Süper Lig\'in her stadyumu gerçek konumunda. Bir ile dokunun, yakınlaşın; bir stadyuma tıklayın, kulübün dünyasına girin.', 'superlig' ); ?></p>

		<ul class="stats">
			<li class="stat">
				<span class="stat__label"><?php esc_html_e( 'Kulüp', 'superlig' ); ?></span>
				<span class="stat__value"><?php echo esc_html( (string) count( $superlig_teams ) ); ?></span>
				<span class="stat__note"><?php echo esc_html( sprintf( /* translators: %d: il sayısı */ __( '%d ilden', 'superlig' ), count( $superlig_provinces ) ) ); ?></span>
			</li>
			<li class="stat">
				<span class="stat__label"><?php esc_html_e( 'Toplam kapasite', 'superlig' ); ?></span>
				<span class="stat__value"><?php echo esc_html( superlig_theme_number( $superlig_capacity ) ); ?></span>
				<span class="stat__note"><?php esc_html_e( 'koltuk, tüm statlar', 'superlig' ); ?></span>
			</li>
			<li class="stat">
				<span class="stat__label"><?php esc_html_e( 'En köklü kulüp', 'superlig' ); ?></span>
				<span class="stat__value"><?php echo esc_html( $superlig_oldest ? (string) $superlig_oldest['kurulus_yili'] : '—' ); ?></span>
				<span class="stat__note"><?php echo esc_html( $superlig_oldest ? $superlig_oldest['ad'] : '' ); ?></span>
			</li>
			<li class="stat">
				<span class="stat__label"><?php esc_html_e( 'Lider', 'superlig' ); ?></span>
				<?php if ( $superlig_leader ) : ?>
					<span class="stat__value"><?php echo esc_html( (string) $superlig_leader['points'] ); ?></span>
					<span class="stat__note"><?php esc_html_e( 'puan', 'superlig' ); ?></span>
				<?php else : ?>
					<span class="stat__value">—</span>
					<span class="stat__note"><?php esc_html_e( 'Canlı veri bekleniyor', 'superlig' ); ?></span>
				<?php endif; ?>
			</li>
		</ul>
	</section>

	<section class="container" aria-labelledby="harita-baslik">
		<h2 id="harita-baslik" class="sr-only"><?php esc_html_e( 'Etkileşimli harita', 'superlig' ); ?></h2>
		<div class="atlas">
			<div class="harita" data-harita data-durum="yukleniyor">
				<div class="harita__tuval" role="region" aria-label="<?php esc_attr_e( 'Süper Lig stadyumları haritası. İşaretler arasında Tab ile gezinin, Enter ile kulübü açın.', 'superlig' ); ?>"></div>

				<div class="harita__durum harita__durum--yukleniyor" aria-hidden="true">
					<div class="iskelet"></div>
				</div>
				<div class="harita__durum harita__durum--hata" role="alert">
					<p><?php esc_html_e( 'Harita yüklenemedi. Kulüplerin tamamı aşağıdaki listede.', 'superlig' ); ?></p>
					<button type="button" class="dugme-metin" data-harita-tekrar><?php esc_html_e( 'Tekrar dene', 'superlig' ); ?></button>
				</div>
				<noscript>
					<div class="harita__durum" style="display:grid">
						<p><?php esc_html_e( 'Harita için JavaScript gerekiyor. Kulüplerin tamamı aşağıdaki listede.', 'superlig' ); ?></p>
					</div>
				</noscript>
			</div>

			<aside class="panel" data-harita-panel aria-live="polite">
				<h3 class="panel__title"><?php esc_html_e( 'İller', 'superlig' ); ?></h3>
				<p class="panel__hint"><?php esc_html_e( 'Harita yükleniyor…', 'superlig' ); ?></p>
			</aside>
		</div>
	</section>

	<section class="section container" aria-labelledby="puan-baslik">
		<div class="section__head">
			<h2 id="puan-baslik"><?php esc_html_e( 'Puan durumu', 'superlig' ); ?></h2>
			<?php if ( superlig_theme_has_core() ) : ?>
				<?php $superlig_meta = superlig_data_meta(); ?>
				<span class="source-line">
					<?php
					echo esc_html(
						$superlig_meta['son_guncelleme']
							? sprintf( /* translators: 1: kaynak, 2: tarih */ __( 'Kaynak: %1$s · Son güncelleme %2$s', 'superlig' ), $superlig_meta['kaynak'], wp_date( 'j M H:i', strtotime( $superlig_meta['son_guncelleme'] ) ) )
							: __( 'Kaynak: — · Henüz senkronize edilmedi', 'superlig' )
					);
					?>
				</span>
			<?php endif; ?>
		</div>
		<?php if ( empty( $superlig_standings ) ) : ?>
			<?php superlig_theme_empty( __( 'Canlı veri bekleniyor', 'superlig' ), __( 'Puan durumu, veri sağlayıcısı bağlandığında burada otomatik olarak görünecek. Site o zamana kadar son bilinen veriyi gösterir; şu an henüz veri yok.', 'superlig' ) ); ?>
		<?php else : ?>
			<div class="tablo-kap">
				<table class="puan-tablo">
					<caption class="sr-only"><?php esc_html_e( 'Süper Lig puan durumu', 'superlig' ); ?></caption>
					<thead><tr>
						<th scope="col">#</th><th scope="col" class="sol"><?php esc_html_e( 'Kulüp', 'superlig' ); ?></th>
						<th scope="col"><abbr title="<?php esc_attr_e( 'Oynanan', 'superlig' ); ?>">O</abbr></th>
						<th scope="col"><abbr title="<?php esc_attr_e( 'Averaj', 'superlig' ); ?>">AV</abbr></th>
						<th scope="col"><abbr title="<?php esc_attr_e( 'Puan', 'superlig' ); ?>">P</abbr></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $superlig_standings as $superlig_row ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $superlig_row['rank_no'] ); ?></td>
							<th scope="row" class="sol"><?php echo esc_html( (string) $superlig_row['team_id'] ); ?></th>
							<td><?php echo esc_html( (string) $superlig_row['played'] ); ?></td>
							<td><?php echo esc_html( (string) ( (int) $superlig_row['gf'] - (int) $superlig_row['ga'] ) ); ?></td>
							<td><strong><?php echo esc_html( (string) $superlig_row['points'] ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>

	<section class="section container" aria-labelledby="kulup-baslik">
		<div class="section__head">
			<h2 id="kulup-baslik"><?php esc_html_e( 'Tüm kulüpler', 'superlig' ); ?></h2>
		</div>
		<?php if ( empty( $superlig_teams ) ) : ?>
			<?php superlig_theme_empty( __( 'Henüz kulüp yok', 'superlig' ), __( 'Panelden kulüp ekleyin veya içe aktarma komutunu çalıştırın.', 'superlig' ) ); ?>
		<?php else : ?>
			<?php get_template_part( 'template-parts/kulup-izgara', null, array( 'teams' => $superlig_teams ) ); ?>
		<?php endif; ?>
	</section>
</main>

<?php
get_footer();
