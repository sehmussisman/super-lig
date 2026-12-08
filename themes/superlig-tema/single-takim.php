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
	$superlig_api     = $superlig_team['api_id'];
	$superlig_matches = superlig_get_fixtures( $superlig_api );
	$superlig_played  = array_reverse( array_values( array_filter( $superlig_matches, static fn( $f ) => 'bitti' === $f['durum'] ) ) );
	$superlig_next    = array_values( array_filter( $superlig_matches, static fn( $f ) => in_array( $f['durum'], array( 'planli', 'canli', 'ertelendi' ), true ) ) );
	$superlig_squad   = superlig_get_squad( $superlig_api );
	$superlig_series  = superlig_get_points_series( $superlig_api );
	$superlig_pos     = array(
		'K' => __( 'Kaleciler', 'superlig' ),
		'D' => __( 'Defans', 'superlig' ),
		'O' => __( 'Orta saha', 'superlig' ),
		'F' => __( 'Forvet', 'superlig' ),
	);
	$superlig_live_note = __( 'Bu bölüm canlı veriyle dolacak. Veri sağlayıcısı bağlandığında kadro, istatistikler, transferler ve fikstür otomatik olarak güncellenir; her bloğun altında kaynak ve son güncelleme zamanı yazar.', 'superlig' );
	?>
	<main id="icerik" style="<?php echo superlig_theme_club_style( $superlig_team ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ile döner. ?>">

		<header class="kulup-hero">
			<span class="kulup-hero__serit" aria-hidden="true"></span>
			<div class="container kulup-hero__inner">
				<div class="kulup-hero__kimlik belir">
					<span data-vt-sabit style="view-transition-name:kulup-rozet"><?php superlig_theme_badge( $superlig_team, 'buyuk' ); ?></span>
					<div>
						<p class="kulup-hero__ust"><?php echo esc_html( $superlig_stadium['il'] ?? '' ); ?><?php echo $superlig_team['kurulus_yili'] ? esc_html( ' · ' . sprintf( /* translators: %d: yıl */ __( 'Kuruluş %d', 'superlig' ), $superlig_team['kurulus_yili'] ) ) : ''; ?></p>
						<h1 class="kulup-hero__ad"><?php echo esc_html( $superlig_team['ad'] ); ?></h1>
						<?php if ( $superlig_team['bolge'] ) : ?>
							<p class="kulup-hero__bolge"><?php echo esc_html( $superlig_team['bolge'] ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<dl class="kulup-hero__rakam belir">
					<div><dt><?php esc_html_e( 'Sıra', 'superlig' ); ?></dt><dd class="num"><?php echo esc_html( $superlig_team['sira'] ? $superlig_team['sira'] . '.' : '—' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Puan', 'superlig' ); ?></dt><dd class="num" <?php echo null !== $superlig_team['puan'] ? 'data-sayac="' . (int) $superlig_team['puan'] . '"' : ''; ?>><?php echo esc_html( null !== $superlig_team['puan'] ? (string) $superlig_team['puan'] : '—' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Averaj', 'superlig' ); ?></dt><dd class="num"><?php echo esc_html( null !== $superlig_team['averaj'] ? ( $superlig_team['averaj'] > 0 ? '+' : '' ) . $superlig_team['averaj'] : '—' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Form', 'superlig' ); ?></dt><dd><?php superlig_theme_form( $superlig_team['form'] ); ?></dd></div>
				</dl>
				<?php if ( $superlig_stadium && null !== $superlig_stadium['lat'] ) : ?>
					<figure class="kulup-hero__stad belir">
						<div class="stad-3d" data-stadyum-3d data-lat="<?php echo esc_attr( (string) $superlig_stadium['lat'] ); ?>" data-lng="<?php echo esc_attr( (string) $superlig_stadium['lng'] ); ?>" role="img" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: stadyum */ __( '%s, 3 boyutlu harita görünümü', 'superlig' ), $superlig_stadium['ad'] ) ); ?>"></div>
						<figcaption>
							<strong><?php echo esc_html( $superlig_stadium['ad'] ); ?></strong>
							<?php if ( ! empty( $superlig_stadium['kapasite'] ) ) : ?>
								<span class="num"><?php echo esc_html( sprintf( /* translators: %s: kapasite */ __( '%s kişilik', 'superlig' ), superlig_theme_number( (int) $superlig_stadium['kapasite'] ) ) ); ?></span>
							<?php endif; ?>
						</figcaption>
					</figure>
				<?php endif; ?>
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
					<div class="mac-merkezi">
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Sıradaki maç', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => array_slice( $superlig_next, 0, 1 ), 'bos' => __( 'Planlanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Son maç', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => array_slice( $superlig_played, 0, 1 ), 'takim' => $superlig_api, 'bos' => __( 'Henüz oynanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
					</div>
					<?php if ( count( $superlig_series ) > 1 ) : ?>
						<h3 class="ara-baslik"><?php esc_html_e( 'Sezonun puan eğrisi', 'superlig' ); ?></h3>
						<?php superlig_theme_points_chart( $superlig_series ); ?>
					<?php endif; ?>
					<p><?php superlig_theme_source_line(); ?></p>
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
					<?php if ( empty( $superlig_squad ) ) : ?>
						<?php superlig_theme_empty( __( 'Kadro: canlı veri bekleniyor', 'superlig' ), $superlig_live_note ); ?>
					<?php else : ?>
						<?php
						foreach ( $superlig_pos as $superlig_p_key => $superlig_p_label ) :
							$superlig_group = array_filter( $superlig_squad, static fn( $pl ) => $pl['position'] === $superlig_p_key );
							if ( ! $superlig_group ) {
								continue;
							}
							?>
							<h3 class="ara-baslik"><?php echo esc_html( $superlig_p_label ); ?> <span class="num">· <?php echo (int) count( $superlig_group ); ?></span></h3>
							<ul class="oyuncu-izgara">
								<?php foreach ( $superlig_group as $superlig_pl ) : ?>
									<li class="oyuncu">
										<span class="oyuncu__no num"><?php echo esc_html( null !== $superlig_pl['number'] ? (string) $superlig_pl['number'] : '' ); ?></span>
										<span class="oyuncu__ad"><?php echo esc_html( $superlig_pl['name'] ); ?></span>
										<span class="oyuncu__alt"><?php echo esc_html( trim( $superlig_pl['nationality'] . ( $superlig_pl['age'] ? ' · ' . $superlig_pl['age'] . ' ' . __( 'yaş', 'superlig' ) : '' ), ' ·' ) ); ?></span>
										<span class="oyuncu__ist num"><span title="<?php esc_attr_e( 'Maç', 'superlig' ); ?>"><?php echo (int) $superlig_pl['apps']; ?> M</span><span title="<?php esc_attr_e( 'Gol', 'superlig' ); ?>"><?php echo (int) $superlig_pl['goals']; ?> G</span><span title="<?php esc_attr_e( 'Asist', 'superlig' ); ?>"><?php echo (int) $superlig_pl['assists']; ?> A</span></span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endforeach; ?>

						<h3 class="ara-baslik"><?php esc_html_e( 'İstatistik tablosu', 'superlig' ); ?></h3>
						<div class="tablo-kap">
							<table class="puan istatistik" data-siralanabilir>
								<caption class="sr-only"><?php esc_html_e( 'Oyuncu istatistikleri; sütun başlığına basarak sıralayın.', 'superlig' ); ?></caption>
								<thead>
									<tr>
										<?php
										$superlig_cols = array(
											array( __( 'Oyuncu', 'superlig' ), 'metin', 'sol' ),
											array( __( 'Mevki', 'superlig' ), 'metin', '' ),
											array( __( 'Maç', 'superlig' ), 'sayi', '' ),
											array( __( 'Gol', 'superlig' ), 'sayi', '' ),
											array( __( 'Asist', 'superlig' ), 'sayi', '' ),
											array( __( 'Sarı', 'superlig' ), 'sayi', 'gizle-mobil' ),
											array( __( 'Kırmızı', 'superlig' ), 'sayi', 'gizle-mobil' ),
										);
										foreach ( $superlig_cols as $superlig_ci => $superlig_col ) :
											?>
											<th scope="col" class="<?php echo esc_attr( $superlig_col[2] ); ?>" data-sutun="<?php echo (int) $superlig_ci; ?>" data-tur="<?php echo esc_attr( $superlig_col[1] ); ?>"><button type="button" class="sirala"><?php echo esc_html( $superlig_col[0] ); ?></button></th>
										<?php endforeach; ?>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $superlig_squad as $superlig_pl ) : ?>
										<tr>
											<th scope="row" class="sol"><?php echo esc_html( $superlig_pl['name'] ); ?></th>
											<td data-deger="<?php echo esc_attr( (string) array_search( $superlig_pl['position'], array( 'K', 'D', 'O', 'F' ), true ) ); ?>"><?php echo esc_html( $superlig_pl['position'] ); ?></td>
											<td class="num"><?php echo (int) $superlig_pl['apps']; ?></td>
											<td class="num"><?php echo (int) $superlig_pl['goals']; ?></td>
											<td class="num"><?php echo (int) $superlig_pl['assists']; ?></td>
											<td class="num gizle-mobil"><?php echo (int) $superlig_pl['yellow']; ?></td>
											<td class="num gizle-mobil"><?php echo (int) $superlig_pl['red']; ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<p><?php superlig_theme_source_line(); ?></p>
					<?php endif; ?>
				</section>

				<!-- Transferler -->
				<section class="sekme-paneli" id="transferler" role="tabpanel" aria-labelledby="sekme-transferler" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['transferler'] ); ?></h2>
					<?php superlig_theme_empty( __( 'Transfer verisi bu kaynakta yok', 'superlig' ), __( 'Bağlı veri kaynağı (ESPN) transfer listesi sunmuyor. Transferler, ücretli bir sağlayıcı bağlandığında veya panelden elle girildiğinde burada görünecek.', 'superlig' ) ); ?>
				</section>

				<!-- Fikstür & Form -->
				<section class="sekme-paneli" id="fikstur" role="tabpanel" aria-labelledby="sekme-fikstur" tabindex="0">
					<h2><?php echo esc_html( $superlig_tabs['fikstur'] ); ?></h2>
					<div class="mac-merkezi">
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Kalan maçlar', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => $superlig_next, 'bos' => __( 'Planlanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
						<div>
							<h3 class="ara-baslik"><?php esc_html_e( 'Oynanan maçlar', 'superlig' ); ?></h3>
							<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => $superlig_played, 'takim' => $superlig_api, 'bos' => __( 'Henüz oynanmış maç yok.', 'superlig' ) ) ); ?>
						</div>
					</div>
					<p><?php superlig_theme_source_line(); ?></p>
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
