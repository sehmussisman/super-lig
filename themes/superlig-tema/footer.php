<?php
/**
 * Sayfa sonu: lig özeti (sezon/hafta, lider, sıradaki maç, son güncelleme) + kulüplere hızlı bağlantılar.
 *
 * Veri kaynakları, lisanslar ve ziyaretçi IP bildirimi /hakkinda sayfasındadır; burada yalnızca bağlantısı durur.
 * Haritanın kendi atfı (i) harita üzerinde kalır.
 *
 * @package Superlig_Tema
 */

defined( 'ABSPATH' ) || exit;

$superlig_f_core   = superlig_theme_has_core();
$superlig_f_teams  = $superlig_f_core ? superlig_get_teams() : array();
$superlig_f_table  = $superlig_f_core ? superlig_get_standings_view() : array();
$superlig_f_week   = $superlig_f_core ? superlig_current_week() : 0;
$superlig_f_next   = $superlig_f_core ? ( superlig_unique_fixtures( 'upcoming', 1 )[0] ?? null ) : null;
$superlig_f_meta   = $superlig_f_core ? superlig_data_meta() : array( 'son_guncelleme' => null );
$superlig_f_leader = $superlig_f_table[0] ?? null;
$superlig_f_about  = get_page_by_path( 'hakkinda' );
?>
<footer class="site-footer">
	<div class="container site-footer__ic">
		<section class="site-footer__ozet" aria-labelledby="footer-ozet">
			<h2 id="footer-ozet" class="site-footer__bas"><?php esc_html_e( 'Süper Lig Atlası', 'superlig' ); ?></h2>
			<dl class="site-footer__bilgi">
				<?php if ( $superlig_f_core ) : ?>
					<div>
						<dt><?php esc_html_e( 'Sezon', 'superlig' ); ?></dt>
						<dd class="num">
							<?php
							echo esc_html( superlig_active_season() );
							if ( $superlig_f_week ) {
								echo esc_html( ' · ' . sprintf( /* translators: %d: hafta */ __( '%d. hafta', 'superlig' ), $superlig_f_week ) );
							}
							?>
						</dd>
					</div>
				<?php endif; ?>
				<?php if ( $superlig_f_leader ) : ?>
					<div>
						<dt><?php esc_html_e( 'Lider', 'superlig' ); ?></dt>
						<dd>
							<?php if ( ! empty( $superlig_f_leader['kulup']['url'] ) ) : ?>
								<a href="<?php echo esc_url( $superlig_f_leader['kulup']['url'] ); ?>"><?php echo esc_html( $superlig_f_leader['ad'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $superlig_f_leader['ad'] ); ?>
							<?php endif; ?>
							<span class="num"> · <?php echo esc_html( sprintf( /* translators: %d: puan */ __( '%d P', 'superlig' ), (int) $superlig_f_leader['puan'] ) ); ?></span>
						</dd>
					</div>
				<?php endif; ?>
				<?php if ( $superlig_f_next ) : ?>
					<div>
						<dt><?php esc_html_e( 'Sıradaki maç', 'superlig' ); ?></dt>
						<dd><?php echo esc_html( $superlig_f_next['ev']['ad'] . ' – ' . $superlig_f_next['dep']['ad'] ); ?> <span class="num">· <?php echo esc_html( $superlig_f_next['tarih'] ); ?></span></dd>
					</div>
				<?php endif; ?>
				<?php if ( ! empty( $superlig_f_meta['son_guncelleme'] ) ) : ?>
					<div>
						<dt><?php esc_html_e( 'Son veri güncellemesi', 'superlig' ); ?></dt>
						<dd class="num"><?php echo esc_html( wp_date( 'j M Y H:i', strtotime( $superlig_f_meta['son_guncelleme'] ) ) ); ?></dd>
					</div>
				<?php endif; ?>
			</dl>
		</section>

		<?php if ( $superlig_f_teams ) : ?>
			<nav class="site-footer__kulupler" aria-labelledby="footer-kulupler">
				<h2 id="footer-kulupler" class="site-footer__bas"><?php esc_html_e( 'Kulüpler', 'superlig' ); ?></h2>
				<ul>
					<?php foreach ( $superlig_f_teams as $superlig_f_t ) : ?>
						<li><a class="truncate" href="<?php echo esc_url( $superlig_f_t['url'] ); ?>"><?php echo esc_html( $superlig_f_t['ad'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>
	</div>

	<div class="container site-footer__alt">
		<?php if ( $superlig_f_about ) : ?>
			<a href="<?php echo esc_url( get_permalink( $superlig_f_about ) ); ?>"><?php esc_html_e( 'Kaynaklar ve gizlilik', 'superlig' ); ?></a>
		<?php endif; ?>
	</div>
</footer>

<?php wp_footer(); ?>
</body>
</html>
