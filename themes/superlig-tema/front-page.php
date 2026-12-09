<?php
/**
 * Ana sayfa: 3D sahne (harita) + canlı lig merkezi.
 *
 * Sahnenin altındaki her şey sunucuda HTML olarak üretilir: JS veya harita olmadan da tam kullanılabilir.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

get_header();

$superlig_core      = superlig_theme_has_core();
$superlig_teams     = $superlig_core ? superlig_get_teams() : array();
$superlig_table     = $superlig_core ? superlig_get_standings_view() : array();
$superlig_week      = $superlig_core ? superlig_current_week() : 0;
$superlig_upcoming  = $superlig_core ? array_slice( superlig_unique_fixtures( 'upcoming', 40 ), 0, 9 ) : array();
$superlig_results   = $superlig_core ? array_slice( superlig_unique_fixtures( 'played', 40 ), 0, 9 ) : array();
$superlig_scorers   = $superlig_core ? superlig_get_top_scorers( 5 ) : array();
$superlig_assists   = $superlig_core ? superlig_get_top_assists( 5 ) : array();
$superlig_cards     = $superlig_core ? superlig_get_top_cards( 5 ) : array();

$superlig_capacity = array_sum( array_map( static fn( $t ) => (int) ( $t['stadyum']['kapasite'] ?? 0 ), $superlig_teams ) );
$superlig_goals    = array_sum( array_column( $superlig_table, 'ag' ) );
$superlig_games    = (int) ( array_sum( array_column( $superlig_table, 'o' ) ) / 2 );
$superlig_leader   = $superlig_table[0] ?? null;
?>

<main id="icerik">

	<!-- ================= 3D SAHNE ================= -->
	<section class="sahne" data-sahne data-durum="yukleniyor" aria-labelledby="sahne-baslik">
		<div class="sahne__harita" data-harita role="region" aria-label="<?php esc_attr_e( 'Süper Lig stadyumlarının 3 boyutlu haritası. İşaretler arasında Tab ile gezinin, Enter ile stadyuma uçun.', 'superlig' ); ?>"></div>
		<button type="button" class="mod-dugme" data-mod-dugme data-hedef="harita" aria-label="<?php esc_attr_e( 'Harita görünümüne geç', 'superlig' ); ?>">
			<span class="mod-dugme__onizleme" aria-hidden="true"></span>
			<span data-mod-ad><?php esc_html_e( 'Harita', 'superlig' ); ?></span>
		</button>

		<header class="sahne__baslik">
			<p class="canli">
				<span class="canli__nokta" aria-hidden="true"></span>
				<?php
				echo esc_html(
					$superlig_week
						? sprintf( /* translators: 1: sezon 2: hafta */ __( '%1$s · %2$d. hafta', 'superlig' ), superlig_active_season(), $superlig_week )
						: ( $superlig_core ? superlig_active_season() : '' )
				);
				?>
			</p>
			<h1 id="sahne-baslik" class="sahne__h1"><span><?php esc_html_e( 'Süper Lig', 'superlig' ); ?></span> <span class="sahne__h1-vurgu"><?php esc_html_e( 'Atlası', 'superlig' ); ?></span></h1>
			<p class="sahne__lead"><?php esc_html_e( '18 kulüp, 18 stadyum, gerçek konumlarında ve gerçek yükseklikleriyle. Bir işarete dokunun, kamera stadyuma uçsun.', 'superlig' ); ?></p>
		</header>

		<?php if ( $superlig_table ) : ?>
			<aside class="bant" data-puan-bandi aria-labelledby="bant-baslik">
				<h2 class="bant__bas" id="bant-baslik"><span><?php esc_html_e( 'Puan durumu', 'superlig' ); ?></span><span class="bant__hafta num"><?php echo esc_html( sprintf( /* translators: %d: hafta */ __( '%d. hafta', 'superlig' ), $superlig_week ) ); ?></span></h2>
				<div data-bant-icerik>
					<ol class="bant__liste">
						<?php foreach ( array_slice( $superlig_table, 0, 8 ) as $superlig_i => $superlig_r ) : ?>
							<li class="bant__satir" style="--i:<?php echo (int) $superlig_i; ?>;<?php echo $superlig_r['kulup'] ? superlig_theme_club_style( $superlig_r['kulup'] ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ile döner. ?>">
								<a class="bant__dugme" href="<?php echo esc_url( $superlig_r['kulup']['url'] ?? '#' ); ?>">
									<span class="bant__sira num"><?php echo (int) $superlig_r['sira']; ?></span>
									<?php if ( $superlig_r['kulup'] ) : ?>
										<?php superlig_theme_badge( $superlig_r['kulup'], 'mini' ); ?>
									<?php else : ?>
										<span class="bant__renk"></span>
									<?php endif; ?>
									<span class="bant__ad"><?php echo esc_html( $superlig_r['ad'] ); ?></span>
									<span class="bant__puan num"><?php echo (int) $superlig_r['puan']; ?></span>
								</a>
							</li>
						<?php endforeach; ?>
					</ol>
				</div>
			</aside>
		<?php endif; ?>

		<div class="cekmece" data-cekmece hidden role="dialog" aria-label="<?php esc_attr_e( 'Kulüp kartı', 'superlig' ); ?>"></div>

		<?php if ( $superlig_results ) : ?>
			<div class="kayan" data-kayan>
				<span class="kayan__etiket"><?php esc_html_e( 'Son sonuçlar', 'superlig' ); ?></span>
				<div class="kayan__pencere" data-kayan-icerik></div>
			</div>
		<?php endif; ?>

		<div class="sahne__durum sahne__durum--yukleniyor" aria-hidden="true">
			<span class="yukleme-logo">SL</span>
			<span class="yukleme-metin"><?php esc_html_e( 'Stadyum ışıkları yanıyor…', 'superlig' ); ?></span>
		</div>
		<div class="sahne__durum sahne__durum--hata" role="alert">
			<p><?php esc_html_e( 'Harita yüklenemedi. Lig bilgilerinin tamamı aşağıda.', 'superlig' ); ?></p>
			<button type="button" class="dugme dugme--hayalet" data-tekrar><?php esc_html_e( 'Tekrar dene', 'superlig' ); ?></button>
		</div>
		<noscript><div class="sahne__durum sahne__durum--noscript"><p><?php esc_html_e( '3D harita için JavaScript gerekiyor. Lig bilgilerinin tamamı aşağıda.', 'superlig' ); ?></p></div></noscript>

		<a class="sahne__asagi" href="#lig-merkezi"><span><?php esc_html_e( 'Lig merkezi', 'superlig' ); ?></span><span aria-hidden="true">↓</span></a>
	</section>

	<!-- ================= KULÜP VİTRİNİ (kaydırmaya bağlı) ================= -->
	<?php get_template_part( 'template-parts/sergi', null, array( 'teams' => $superlig_teams ) ); ?>

	<!-- ================= LİG MERKEZİ ================= -->
	<div id="lig-merkezi" class="lig-merkezi">

		<section class="container rakamlar belir" aria-label="<?php esc_attr_e( 'Sezon rakamları', 'superlig' ); ?>">
			<ul class="rakam-listesi">
				<li class="rakam"><span class="rakam__deger num" data-sayac="<?php echo (int) count( $superlig_teams ); ?>"><?php echo (int) count( $superlig_teams ); ?></span><span class="rakam__ad"><?php esc_html_e( 'Kulüp', 'superlig' ); ?></span></li>
				<li class="rakam"><span class="rakam__deger num" data-sayac="<?php echo (int) $superlig_games; ?>"><?php echo esc_html( superlig_theme_number( $superlig_games ) ); ?></span><span class="rakam__ad"><?php esc_html_e( 'Oynanan maç', 'superlig' ); ?></span></li>
				<li class="rakam"><span class="rakam__deger num" data-sayac="<?php echo (int) $superlig_goals; ?>"><?php echo esc_html( superlig_theme_number( $superlig_goals ) ); ?></span><span class="rakam__ad"><?php esc_html_e( 'Atılan gol', 'superlig' ); ?></span></li>
				<li class="rakam"><span class="rakam__deger num" data-sayac="<?php echo (int) $superlig_capacity; ?>"><?php echo esc_html( superlig_theme_number( $superlig_capacity ) ); ?></span><span class="rakam__ad"><?php esc_html_e( 'Toplam stat kapasitesi', 'superlig' ); ?></span></li>
			</ul>
		</section>

		<section class="container bolum belir" aria-labelledby="puan-baslik">
			<div class="bolum__bas">
				<h2 id="puan-baslik"><?php esc_html_e( 'Puan durumu', 'superlig' ); ?></h2>
				<?php superlig_theme_source_line(); ?>
			</div>
			<?php if ( empty( $superlig_table ) ) : ?>
				<?php superlig_theme_empty( __( 'Veriler güncelleniyor', 'superlig' ), __( 'Puan durumu ilk senkronizasyondan sonra burada görünecek.', 'superlig' ) ); ?>
			<?php else : ?>
				<?php get_template_part( 'template-parts/puan-tablosu', null, array( 'rows' => $superlig_table ) ); ?>
			<?php endif; ?>
		</section>

		<section class="container bolum belir" aria-labelledby="mac-baslik">
			<div class="bolum__bas">
				<h2 id="mac-baslik"><?php esc_html_e( 'Maç merkezi', 'superlig' ); ?></h2>
				<?php superlig_theme_source_line(); ?>
			</div>
			<div class="mac-merkezi">
				<div>
					<h3 class="ara-baslik"><?php esc_html_e( 'Sıradaki maçlar', 'superlig' ); ?></h3>
					<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => $superlig_upcoming, 'bos' => __( 'Planlanmış maç yok.', 'superlig' ) ) ); ?>
				</div>
				<div>
					<h3 class="ara-baslik"><?php esc_html_e( 'Son sonuçlar', 'superlig' ); ?></h3>
					<?php get_template_part( 'template-parts/mac-listesi', null, array( 'maclar' => $superlig_results, 'bos' => __( 'Henüz oynanmış maç yok.', 'superlig' ) ) ); ?>
				</div>
			</div>
		</section>

		<?php if ( $superlig_scorers ) : ?>
			<section class="container bolum belir" aria-labelledby="lider-baslik">
				<div class="bolum__bas">
					<h2 id="lider-baslik"><?php esc_html_e( 'İstatistik liderleri', 'superlig' ); ?></h2>
					<?php superlig_theme_source_line(); ?>
				</div>
				<div class="liderler">
					<?php
					get_template_part( 'template-parts/lider-listesi', null, array( 'baslik' => __( 'Gol krallığı', 'superlig' ), 'liste' => $superlig_scorers, 'alan' => 'goals', 'birim' => __( 'gol', 'superlig' ) ) );
					get_template_part( 'template-parts/lider-listesi', null, array( 'baslik' => __( 'Asist krallığı', 'superlig' ), 'liste' => $superlig_assists, 'alan' => 'assists', 'birim' => __( 'asist', 'superlig' ) ) );
					get_template_part( 'template-parts/lider-listesi', null, array( 'baslik' => __( 'Disiplin (kart)', 'superlig' ), 'liste' => $superlig_cards, 'alan' => 'kart', 'birim' => '' ) );
					?>
				</div>
			</section>
		<?php endif; ?>

		<section class="container bolum belir" aria-labelledby="kulup-baslik">
			<div class="bolum__bas">
				<h2 id="kulup-baslik"><?php esc_html_e( 'Kulüpler', 'superlig' ); ?></h2>
			</div>
			<?php if ( empty( $superlig_teams ) ) : ?>
				<?php superlig_theme_empty( __( 'Henüz kulüp yok', 'superlig' ), __( 'Panelden kulüp ekleyin veya içe aktarma komutunu çalıştırın.', 'superlig' ) ); ?>
			<?php else : ?>
				<?php get_template_part( 'template-parts/kulup-izgara', null, array( 'teams' => $superlig_teams ) ); ?>
			<?php endif; ?>
		</section>
	</div>
</main>

<?php
get_footer();
