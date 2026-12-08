<?php
/**
 * Kulüp ızgarası (ana sayfa ve kulüpler arşivi ortak).
 *
 * @package Superlig_Tema
 *
 * @var array $args { @type array $teams superlig_get_team() çıktıları }
 */

defined( 'ABSPATH' ) || exit;

$superlig_list = $args['teams'] ?? array();
?>
<ul class="kulup-izgara">
	<?php foreach ( $superlig_list as $superlig_i => $superlig_team ) : ?>
		<li class="belir" style="--i:<?php echo (int) ( $superlig_i % 6 ); ?>">
			<a class="kulup-kart" href="<?php echo esc_url( $superlig_team['url'] ); ?>" data-vt-rozet style="<?php echo superlig_theme_club_style( $superlig_team ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ile döner. ?>">
				<span class="kulup-kart__serit" aria-hidden="true"></span>
				<?php superlig_theme_badge( $superlig_team ); ?>
				<span class="kulup-kart__govde">
					<span class="kulup-kart__ad truncate"><?php echo esc_html( $superlig_team['ad'] ); ?></span>
					<?php if ( $superlig_team['stadyum'] ) : ?>
						<span class="kulup-kart__alt truncate"><?php echo esc_html( $superlig_team['stadyum']['ad'] ); ?></span>
						<span class="kulup-kart__alt"><?php echo esc_html( $superlig_team['stadyum']['il'] ); ?></span>
					<?php endif; ?>
				</span>
				<?php if ( $superlig_team['sira'] ) : ?>
					<span class="kulup-kart__sira">
						<span class="num"><?php echo (int) $superlig_team['sira']; ?></span>
						<small><?php echo esc_html( sprintf( /* translators: %d: puan */ __( '%d P', 'superlig' ), (int) $superlig_team['puan'] ) ); ?></small>
					</span>
				<?php endif; ?>
			</a>
		</li>
	<?php endforeach; ?>
</ul>
