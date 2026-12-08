<?php
/**
 * Kulüp profili: /takim/{slug}/ — kulüp renklerine bürünen hero + 5 erişilebilir sekme.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();

while ( have_posts() ) :
	the_post();

	$superlig_team = superlig_theme_has_core() ? superlig_get_team( get_the_ID() ) : null;
	if ( ! $superlig_team ) {
		superlig_theme_empty( __( 'Kulüp verisi yok', 'superlig' ), __( 'Süper Lig Atlası – Çekirdek eklentisi etkin değil.', 'superlig' ) );
		continue;
	}
	$superlig_stadium = $superlig_team['stadyum'];

	$superlig_tabs = array(
		'genel'       => __( 'Genel Bakış', 'superlig' ),
		'tarihce'     => __( 'Tarihçe & Başarılar', 'superlig' ),
		'istatistik'  => __( 'Kadro & İstatistik', 'superlig' ),
		'transferler' => __( 'Transferler', 'superlig' ),
		'fikstur'     => __( 'Fikstür & Form', 'superlig' ),
	);
	$superlig_live_note = __( 'Bu bölüm canlı veriyle dolacak. Veri sağlayıcısı bağlandığında kadro, istatistikler, transferler ve fikstür otomatik olarak güncellenir; her bloğun altında kaynak ve son güncelleme zamanı yazar.', 'superlig' );
	?>
	<main id="icerik" style="<?php echo superlig_theme_club_style( $superlig_team ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ile döner. ?>">

		<header class="kulup-hero">
			<div class="container kulup-hero__inner">
				<?php superlig_theme_badge( $superlig_team, 'buyuk' ); ?>
				<div>
					<h1><?php echo esc_html( $superlig_team['ad'] ); ?></h1>
					<ul class="kulup-hero__bilgi">
						<?php if ( $superlig_team['kurulus_yili'] ) : ?>
							<li><?php echo esc_html( sprintf( /* translators: %d: yıl */ __( 'Kuruluş %d', 'superlig' ), $superlig_team['kurulus_yili'] ) ); ?></li>
						<?php endif; ?>
						<?php if ( $superlig_stadium ) : ?>
							<li><?php echo esc_html( $superlig_stadium['il'] ); ?></li>
							<li><?php echo esc_html( $superlig_stadium['ad'] ); ?></li>
						<?php endif; ?>
						<?php if ( $superlig_team['sira'] ) : ?>
							<li><?php echo esc_html( sprintf( /* translators: %d: sıra */ __( 'Ligde %d.', 'superlig' ), $superlig_team['sira'] ) ); ?></li>
						<?php endif; ?>
					</ul>
				</div>
			</div>
		</header>

		<div data-sekmeler>
			<div class="sekme-cubugu">
				<div class="container">
					<div class="sekmeler" role="tablist" aria-label="<?php esc_attr_e( 'Kulüp bölümleri', 'superlig' ); ?>" hidden>
						<?php foreach ( $superlig_tabs as $superlig_id => $superlig_label ) : ?>
							<button type="button" class="sekme" role="tab" id="sekme-<?php echo esc_attr( $superlig_id ); ?>" aria-controls="<?php echo esc_attr( $superlig_id ); ?>" aria-selected="false" tabindex="-1"><?php echo esc_html( $superlig_label ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<div class="container">
				<!-- Genel Bakış -->
				<section class="sekme-paneli" id="genel" role="tabpanel" aria-labelledby="sekme-genel" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['genel'] ); ?></h2>
					<dl class="bilgi">
						<div><dt><?php esc_html_e( 'Kuruluş', 'superlig' ); ?></dt><dd class="num"><?php echo esc_html( $superlig_team['kurulus_yili'] ? (string) $superlig_team['kurulus_yili'] : '—' ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Şehir', 'superlig' ); ?></dt><dd><?php echo esc_html( $superlig_stadium['il'] ?? '—' ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Stadyum', 'superlig' ); ?></dt><dd><?php echo esc_html( $superlig_stadium['ad'] ?? '—' ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Kapasite', 'superlig' ); ?></dt><dd class="num"><?php echo esc_html( ! empty( $superlig_stadium['kapasite'] ) ? superlig_theme_number( (int) $superlig_stadium['kapasite'] ) : '—' ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Teknik direktör', 'superlig' ); ?></dt><dd><?php echo esc_html( '' !== $superlig_team['teknik_direktor'] ? $superlig_team['teknik_direktor'] : '—' ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Ligdeki sıra', 'superlig' ); ?></dt><dd class="num"><?php echo esc_html( $superlig_team['sira'] ? $superlig_team['sira'] . '.' : '—' ); ?></dd></div>
					</dl>
					<?php if ( ! $superlig_team['sira'] ) : ?>
						<p class="kaynak-notu"><?php esc_html_e( 'Sıra, puan ve form: canlı veri bekleniyor.', 'superlig' ); ?></p>
					<?php endif; ?>
				</section>

				<!-- Tarihçe & Başarılar -->
				<section class="sekme-paneli" id="tarihce" role="tabpanel" aria-labelledby="sekme-tarihce" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['tarihce'] ); ?></h2>
					<ul class="vitrin">
						<?php
						$superlig_cups = array(
							'lig'        => __( 'Lig şampiyonluğu', 'superlig' ),
							'kupa'       => __( 'Türkiye Kupası', 'superlig' ),
							'super_kupa' => __( 'Süper Kupa', 'superlig' ),
						);
						foreach ( $superlig_cups as $superlig_key => $superlig_cup_label ) :
							$superlig_count = $superlig_team['kupalar'][ $superlig_key ];
							?>
							<li class="kupa">
								<span class="kupa__sayi <?php echo '' === $superlig_count ? 'kupa__sayi--yok' : ''; ?>"><?php echo esc_html( '' === $superlig_count ? '—' : $superlig_count ); ?></span>
								<span class="kupa__ad"><?php echo esc_html( $superlig_cup_label ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
					<?php if ( '' === $superlig_team['kupalar']['lig'] && '' === $superlig_team['kupalar']['kupa'] ) : ?>
						<p class="kaynak-notu"><?php esc_html_e( 'Kupa sayıları henüz doğrulanmadı; TFF ve kulübün resmi sitesinden girilecek.', 'superlig' ); ?></p>
					<?php endif; ?>

					<div class="icerik">
						<?php if ( '' !== trim( get_the_content() ) ) : ?>
							<?php the_content(); ?>
						<?php else : ?>
							<?php superlig_theme_empty( __( 'Tarihçe henüz yazılmadı', 'superlig' ), __( 'Kulübün kuruluş hikâyesi doğrulanmış kaynaklardan eklendiğinde burada yer alacak.', 'superlig' ) ); ?>
						<?php endif; ?>
					</div>
				</section>

				<!-- Kadro & İstatistik -->
				<section class="sekme-paneli" id="istatistik" role="tabpanel" aria-labelledby="sekme-istatistik" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['istatistik'] ); ?></h2>
					<?php superlig_theme_empty( __( 'Kadro: canlı veri bekleniyor', 'superlig' ), $superlig_live_note ); ?>
				</section>

				<!-- Transferler -->
				<section class="sekme-paneli" id="transferler" role="tabpanel" aria-labelledby="sekme-transferler" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['transferler'] ); ?></h2>
					<?php superlig_theme_empty( __( 'Transferler: canlı veri bekleniyor', 'superlig' ), $superlig_live_note ); ?>
				</section>

				<!-- Fikstür & Form -->
				<section class="sekme-paneli" id="fikstur" role="tabpanel" aria-labelledby="sekme-fikstur" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['fikstur'] ); ?></h2>
					<?php superlig_theme_empty( __( 'Fikstür: canlı veri bekleniyor', 'superlig' ), $superlig_live_note ); ?>
				</section>

				<?php if ( '' !== $superlig_team['kaynak'] || ! empty( $superlig_stadium['kaynak'] ) ) : ?>
					<p class="kaynak-notu">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: kulüp kaynağı, 2: koordinat kaynağı */
								__( 'Kaynak: %1$s · Stadyum koordinatı: %2$s', 'superlig' ),
								$superlig_team['kaynak'],
								$superlig_stadium['kaynak'] ?? '—'
							)
						);
						?>
					</p>
				<?php endif; ?>
			</div>
		</div>
	</main>
	<?php
endwhile;

get_footer();
