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
	<?php foreach ( $superlig_list as $superlig_team ) : ?>
		<li>
			<a class="kulup-kart" href="<?php echo esc_url( $superlig_team['url'] ); ?>" style="<?php echo superlig_theme_club_style( $superlig_team ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fonksiyon esc_attr ile döndürüyor. ?>">
				<?php superlig_theme_badge( $superlig_team ); ?>
				<span class="kulup-kart__govde">
					<span class="kulup-kart__ad truncate"><?php echo esc_html( $superlig_team['ad'] ); ?></span>
					<?php if ( $superlig_team['stadyum'] ) : ?>
						<span class="kulup-kart__alt truncate"><?php echo esc_html( $superlig_team['stadyum']['ad'] ); ?></span>
						<span class="kulup-kart__alt">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: il, 2: kapasite */
									__( '%1$s · %2$s kişi', 'superlig' ),
									$superlig_team['stadyum']['il'],
									superlig_theme_number( (int) $superlig_team['stadyum']['kapasite'] )
								)
							);
							?>
						</span>
					<?php endif; ?>
				</span>
			</a>
		</li>
	<?php endforeach; ?>
</ul>
