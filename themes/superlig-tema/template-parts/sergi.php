<?php
/**
 * Kulüp sergisi: kaydırmaya bağlı sahne ("18 kulüp. 1 lig.").
 *
 * JS yoksa veya hareket azaltılmışsa: yatay kaydırılan, her kartı kulüp renginde bir şerit.
 * JS varsa (sergi.js): bölüm ekrana sabitlenir, kaydırdıkça armalar bir yay üzerinde döner,
 * zemin sıradaki kulübün düz rengine geçer (kulüp renkleri arasında gradyan YOK).
 *
 * @package Superlig_Tema
 *
 * @var array $args { @type array $teams superlig_get_team() çıktıları }
 */

defined( 'ABSPATH' ) || exit;

$superlig_list = array_values( $args['teams'] ?? array() );
if ( ! $superlig_list ) {
	return;
}
// Puan sırasına göre (sırası olmayan sona).
usort( $superlig_list, static fn( $a, $b ) => ( $a['sira'] ?? 99 ) <=> ( $b['sira'] ?? 99 ) );
$superlig_n = count( $superlig_list );
?>
<section class="sergi" data-sergi aria-labelledby="sergi-baslik" style="--n:<?php echo (int) $superlig_n; ?>">
	<div class="sergi__sahne" data-sergi-sahne>
		<h2 id="sergi-baslik" class="sergi__baslik">
			<?php
			/* translators: %d: kulüp sayısı */
			echo esc_html( sprintf( __( '%d kulüp. 1 lig.', 'superlig' ), $superlig_n ) );
			?>
		</h2>

		<ol class="sergi__liste">
			<?php foreach ( $superlig_list as $superlig_i => $superlig_t ) : ?>
				<?php
				$superlig_lig = (int) $superlig_t['kupalar']['lig'];
				$superlig_st  = $superlig_t['stadyum'];
				?>
				<li class="sergi__kart" data-sergi-kart style="<?php echo superlig_theme_club_style( $superlig_t ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ile döner. ?>">
					<p class="sergi__dev" aria-hidden="true"><?php echo esc_html( $superlig_t['ad'] ); ?></p>

					<a class="sergi__arma" href="<?php echo esc_url( $superlig_t['url'] ); ?>" tabindex="-1" aria-hidden="true">
						<?php if ( $superlig_t['logo'] ) : ?>
							<img src="<?php echo esc_url( $superlig_t['logo'] ); ?>" alt="" width="256" height="256" decoding="async" fetchpriority="low">
						<?php else : ?>
							<span class="sergi__monogram"><?php echo esc_html( $superlig_t['kisa_ad'] ); ?></span>
						<?php endif; ?>
					</a>

					<div class="sergi__bilgi">
						<p class="sergi__ust">
							<?php if ( $superlig_t['sira'] ) : ?>
								<span class="num"><?php echo esc_html( sprintf( /* translators: %d: sıra */ __( '%d. sırada', 'superlig' ), (int) $superlig_t['sira'] ) ); ?></span>
								<span aria-hidden="true">·</span>
								<span class="num"><?php echo esc_html( sprintf( /* translators: %d: puan */ __( '%d puan', 'superlig' ), (int) $superlig_t['puan'] ) ); ?></span>
							<?php endif; ?>
						</p>
						<h3 class="sergi__ad"><?php echo esc_html( $superlig_t['ad'] ); ?></h3>
						<dl class="sergi__olgular">
							<?php if ( $superlig_st ) : ?>
								<div><dt><?php esc_html_e( 'Şehir', 'superlig' ); ?></dt><dd><?php echo esc_html( $superlig_st['il'] ); ?></dd></div>
								<div><dt><?php esc_html_e( 'Stadyum', 'superlig' ); ?></dt><dd><?php echo esc_html( $superlig_st['ad'] ); ?></dd></div>
							<?php endif; ?>
							<?php if ( $superlig_t['kurulus_yili'] ) : ?>
								<div><dt><?php esc_html_e( 'Kuruluş', 'superlig' ); ?></dt><dd class="num"><?php echo (int) $superlig_t['kurulus_yili']; ?></dd></div>
							<?php endif; ?>
							<?php if ( $superlig_lig > 0 ) : ?>
								<div><dt><?php esc_html_e( 'Şampiyonluk', 'superlig' ); ?></dt><dd class="num"><?php echo (int) $superlig_lig; ?></dd></div>
							<?php endif; ?>
						</dl>
						<a class="sergi__git" href="<?php echo esc_url( $superlig_t['url'] ); ?>">
							<?php
							/* translators: %s: kulüp adı */
							echo esc_html( sprintf( __( '%s sayfasına git', 'superlig' ), $superlig_t['ad'] ) );
							?>
							<span aria-hidden="true">→</span>
						</a>
					</div>
				</li>
			<?php endforeach; ?>
		</ol>

		<div class="sergi__ilerleme" aria-hidden="true">
			<span class="sergi__sayac num" data-sergi-sayac>01 / <?php echo esc_html( str_pad( (string) $superlig_n, 2, '0', STR_PAD_LEFT ) ); ?></span>
			<span class="sergi__cubuk"><span data-sergi-cubuk></span></span>
		</div>
	</div>
</section>
