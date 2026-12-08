<?php
/**
 * Maç kartları (TV skor bandı görünümü).
 *
 * @package Superlig_Tema
 *
 * @var array $args { @type array $maclar, @type string $bos, @type string $takim (opsiyonel: sonuç rengi için takım kimliği) }
 */

defined( 'ABSPATH' ) || exit;

$superlig_list = $args['maclar'] ?? array();
$superlig_for  = (string) ( $args['takim'] ?? '' );

if ( empty( $superlig_list ) ) {
	superlig_theme_empty( __( 'Maç yok', 'superlig' ), (string) ( $args['bos'] ?? '' ) );
	return;
}

$superlig_side = static function ( array $t ): void {
	$tag = ! empty( $t['url'] ) ? 'a' : 'span';
	printf( '<%1$s class="skor__takim"%2$s>', esc_html( $tag ), 'a' === $tag ? ' href="' . esc_url( $t['url'] ) . '" data-vt-rozet' : '' );
	superlig_theme_badge( $t, 'mini' );
	printf( '<span class="skor__ad truncate">%s</span></%s>', esc_html( $t['ad'] ), esc_html( $tag ) );
};
?>
<ul class="skor-listesi">
	<?php
	foreach ( $superlig_list as $superlig_f ) :
		$superlig_played = null !== $superlig_f['ev_gol'];
		$superlig_res    = $superlig_for && $superlig_played ? superlig_result_for( $superlig_f, $superlig_for ) : '';
		?>
		<li class="skor<?php echo $superlig_res ? ' skor--' . esc_attr( strtolower( $superlig_res ) ) : ''; ?>">
			<span class="skor__tarih num"><?php echo esc_html( $superlig_f['tarih'] ); ?></span>
			<span class="skor__govde">
				<?php $superlig_side( $superlig_f['ev'] ); ?>
				<span class="skor__orta num">
					<?php if ( $superlig_played ) : ?>
						<?php echo (int) $superlig_f['ev_gol']; ?><span aria-hidden="true">–</span><span class="sr-only"> - </span><?php echo (int) $superlig_f['dep_gol']; ?>
					<?php elseif ( 'ertelendi' === $superlig_f['durum'] ) : ?>
						<?php esc_html_e( 'ERT', 'superlig' ); ?>
					<?php else : ?>
						<?php echo esc_html( wp_date( 'H:i', strtotime( $superlig_f['tarih_utc'] . ' UTC' ) ) ); ?>
					<?php endif; ?>
				</span>
				<?php $superlig_side( $superlig_f['dep'] ); ?>
			</span>
			<?php if ( $superlig_res ) : ?>
				<?php superlig_theme_form( $superlig_res ); ?>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
