<?php
/**
 * Tam puan tablosu: bölge şeridi, form çipleri, bölge açıklaması.
 *
 * @package Superlig_Tema
 *
 * @var array $args { @type array $rows superlig_get_standings_view() }
 */

defined( 'ABSPATH' ) || exit;

$superlig_rows  = $args['rows'] ?? array();
$superlig_zones = array();
?>
<div class="tablo-kap">
	<table class="puan">
		<caption class="sr-only"><?php esc_html_e( 'Süper Lig puan durumu', 'superlig' ); ?></caption>
		<thead>
			<tr>
				<th scope="col" class="puan__sira">#</th>
				<th scope="col" class="sol"><?php esc_html_e( 'Kulüp', 'superlig' ); ?></th>
				<th scope="col"><abbr title="<?php esc_attr_e( 'Oynanan', 'superlig' ); ?>">O</abbr></th>
				<th scope="col" class="gizle-mobil"><abbr title="<?php esc_attr_e( 'Galibiyet', 'superlig' ); ?>">G</abbr></th>
				<th scope="col" class="gizle-mobil"><abbr title="<?php esc_attr_e( 'Beraberlik', 'superlig' ); ?>">B</abbr></th>
				<th scope="col" class="gizle-mobil"><abbr title="<?php esc_attr_e( 'Mağlubiyet', 'superlig' ); ?>">M</abbr></th>
				<th scope="col" class="gizle-mobil"><abbr title="<?php esc_attr_e( 'Atılan – yenilen gol', 'superlig' ); ?>">Gol</abbr></th>
				<th scope="col"><abbr title="<?php esc_attr_e( 'Averaj', 'superlig' ); ?>">Av</abbr></th>
				<th scope="col"><abbr title="<?php esc_attr_e( 'Puan', 'superlig' ); ?>">P</abbr></th>
				<th scope="col" class="gizle-tablet"><?php esc_html_e( 'Form', 'superlig' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			foreach ( $superlig_rows as $superlig_r ) :
				$superlig_c = $superlig_r['kulup'];
				if ( $superlig_r['bolge'] ) {
					$superlig_zones[ $superlig_r['bolge'] ] = sanitize_hex_color( $superlig_r['bolge_r'] );
				}
				?>
				<tr class="puan__satir" style="<?php echo $superlig_c ? superlig_theme_club_style( $superlig_c ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo $superlig_r['bolge_r'] && sanitize_hex_color( $superlig_r['bolge_r'] ) ? '--bolge:' . esc_attr( sanitize_hex_color( $superlig_r['bolge_r'] ) ) . ';' : ''; ?>">
					<td class="puan__sira num">
						<span class="puan__bolge" <?php echo $superlig_r['bolge'] ? 'title="' . esc_attr( $superlig_r['bolge'] ) . '"' : ''; ?>></span>
						<?php echo (int) $superlig_r['sira']; ?>
					</td>
					<th scope="row" class="sol">
						<?php if ( $superlig_c ) : ?>
							<a class="puan__kulup" href="<?php echo esc_url( $superlig_c['url'] ); ?>" data-vt-rozet>
								<?php superlig_theme_badge( $superlig_c, 'mini' ); ?>
								<span class="truncate"><?php echo esc_html( $superlig_r['ad'] ); ?></span>
							</a>
						<?php else : ?>
							<?php echo esc_html( $superlig_r['ad'] ); ?>
						<?php endif; ?>
					</th>
					<td class="num"><?php echo (int) $superlig_r['o']; ?></td>
					<td class="num gizle-mobil"><?php echo (int) $superlig_r['g']; ?></td>
					<td class="num gizle-mobil"><?php echo (int) $superlig_r['b']; ?></td>
					<td class="num gizle-mobil"><?php echo (int) $superlig_r['m']; ?></td>
					<td class="num gizle-mobil"><?php echo (int) $superlig_r['ag']; ?>:<?php echo (int) $superlig_r['yg']; ?></td>
					<td class="num"><?php echo esc_html( ( $superlig_r['av'] > 0 ? '+' : '' ) . $superlig_r['av'] ); ?></td>
					<td class="num puan__puan"><?php echo (int) $superlig_r['puan']; ?></td>
					<td class="gizle-tablet"><?php superlig_theme_form( $superlig_r['form'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
<?php if ( $superlig_zones ) : ?>
	<ul class="bolge-aciklama">
		<?php foreach ( $superlig_zones as $superlig_label => $superlig_color ) : ?>
			<li><span class="bolge-aciklama__renk" style="<?php echo $superlig_color ? '--bolge:' . esc_attr( $superlig_color ) : ''; ?>"></span><?php echo esc_html( $superlig_label ); ?></li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
